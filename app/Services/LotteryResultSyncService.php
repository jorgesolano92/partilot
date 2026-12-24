<?php

namespace App\Services;

use App\Jobs\NotifyLotteryResultsPublishedJob;
use App\Mail\LotteryResultsMissingAlertMail;
use App\Models\Lottery;
use App\Models\LotteryResult;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Sincroniza resultados oficiales desde SELAE (buscadorSorteos) hacia lottery_results,
 * evitando peticiones innecesarias mediante agrupación por fecha y backoff escalonado.
 */
class LotteryResultSyncService
{
    public const SELAE_BUSCADOR_URL = 'https://www.loteriasyapuestas.es/servicios/buscadorSorteos';

    /**
     * Construye la URL oficial de SELAE para la fecha de un sorteo.
     */
    public function buildSelaeUrlForDate(Carbon $date): string
    {
        $ymd = $date->format('Ymd');

        return self::SELAE_BUSCADOR_URL
            . '?game_id=LNAC&celebrados=true'
            . '&fechaInicioInclusiva=' . $ymd
            . '&fechaFinInclusiva=' . $ymd;
    }

    /**
     * Sincroniza todos los sorteos celebrados que aún no tienen resultados en lottery_results.
     *
     * @return array{checked: int, saved: int, skipped_backoff: int, not_published: int, errors: int, pedreas_filled: int}
     */
    public function syncPendingLotteries(bool $force = false): array
    {
        $stats = [
            'checked' => 0,
            'saved' => 0,
            'skipped_backoff' => 0,
            'not_published' => 0,
            'errors' => 0,
            'pedreas_filled' => 0,
        ];

        $now = now();
        $minCutoffDate = $now->copy()->subDays(7)->startOfDay();

        $pendingLotteries = Lottery::query()
            ->doesntHave('result')
            ->whereDate('draw_date', '>=', $minCutoffDate)
            ->whereDate('draw_date', '<=', $now->toDateString())
            ->orderBy('draw_date')
            ->get();

        if ($pendingLotteries->isEmpty()) {
            $stats['pedreas_filled'] = $this->fillMissingNavidadPedreas($minCutoffDate, $now);

            return $stats;
        }

        // Filtrar por hora del sorteo (+20 min de margen) y backoff escalonado
        $eligibleByDate = [];
        foreach ($pendingLotteries as $lottery) {
            $drawAt = $this->resolveDrawDateTime($lottery);
            if ($drawAt->copy()->addMinutes(20)->isFuture()) {
                continue;
            }

            if (!$force && !$this->shouldAttemptSyncNow($lottery, $drawAt, $now)) {
                $stats['skipped_backoff']++;
                continue;
            }

            $dateKey = $lottery->draw_date->format('Y-m-d');
            $eligibleByDate[$dateKey][] = $lottery;
        }

        if (empty($eligibleByDate)) {
            return $stats;
        }

        foreach ($eligibleByDate as $dateKey => $lotteriesForDate) {
            /** @var array<int, Lottery> $lotteriesForDate */
            $dateCarbon = Carbon::parse($dateKey);
            $url = $this->buildSelaeUrlForDate($dateCarbon);

            try {
                $payload = $this->fetchSelaeJson($url);
            } catch (\Throwable $e) {
                $stats['errors']++;
                Log::warning('SyncLotteryResults: error consultando SELAE', [
                    'date' => $dateKey,
                    'error' => $e->getMessage(),
                ]);
                foreach ($lotteriesForDate as $lottery) {
                    $this->markSyncAttempt($lottery->id, $now);
                    $this->notifySuperAdminsIfOverdue24h($lottery, $now, 'Error al consultar SELAE: ' . $e->getMessage());
                }
                continue;
            }

            foreach ($lotteriesForDate as $lottery) {
                $stats['checked']++;
                $this->markSyncAttempt($lottery->id, $now);

                $matched = $this->matchLotteryFromSelaePayload($lottery, $payload);
                if (!$matched || empty($matched['primerPremio']['decimo'])) {
                    $stats['not_published']++;
                    $this->notifySuperAdminsIfOverdue24h($lottery, $now);
                    continue;
                }

                $this->upsertLotteryResult($lottery, $matched, null);
                Cache::forget($this->attemptCacheKey($lottery->id));
                $stats['saved']++;
            }
        }

        $stats['pedreas_filled'] = $this->fillMissingNavidadPedreas($minCutoffDate, $now);

        return $stats;
    }

    /**
     * Completa pedreas de sorteos de Navidad que ya tienen resultados pero se quedaron sin ellas.
     */
    private function fillMissingNavidadPedreas(Carbon $minCutoffDate, Carbon $now): int
    {
        $filled = 0;
        $lotteries = Lottery::query()
            ->with(['result', 'lotteryType'])
            ->whereHas('result')
            ->whereDate('draw_date', '>=', $minCutoffDate)
            ->whereDate('draw_date', '<=', $now->toDateString())
            ->orderBy('draw_date')
            ->get();

        $payloadByDate = [];

        foreach ($lotteries as $lottery) {
            if (!$this->isNavidadLottery($lottery) || !$lottery->result) {
                continue;
            }

            $existingPedreas = is_array($lottery->result->pedreas) ? $lottery->result->pedreas : [];
            if (count($existingPedreas) > 0) {
                continue;
            }

            $drawAt = $this->resolveDrawDateTime($lottery);
            if ($drawAt->copy()->addMinutes(20)->isFuture()) {
                continue;
            }

            $dateKey = $lottery->draw_date->format('Y-m-d');
            if (!array_key_exists($dateKey, $payloadByDate)) {
                try {
                    $payloadByDate[$dateKey] = $this->fetchSelaeJson($this->buildSelaeUrlForDate(Carbon::parse($dateKey)));
                } catch (\Throwable $e) {
                    $payloadByDate[$dateKey] = null;
                    Log::warning('SyncLotteryResults: no se pudieron consultar resultados para completar pedreas', [
                        'date' => $dateKey,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $payload = $payloadByDate[$dateKey];
            if (!is_array($payload)) {
                continue;
            }

            $matched = $this->matchLotteryFromSelaePayload($lottery, $payload);
            if (!$matched || ($matched['tipoSorteo'] ?? null) !== 'N') {
                continue;
            }

            $pedreas = $this->resolvePedreasForNavidad($matched, []);
            if (count($pedreas) === 0) {
                Log::warning('SyncLotteryResults: el sorteo de Navidad sigue sin pedreas', [
                    'lottery_id' => $lottery->id,
                    'lottery_name' => $lottery->name,
                ]);
                continue;
            }

            $lottery->result->update(['pedreas' => $pedreas]);
            $filled++;
            Log::info('SyncLotteryResults: pedreas completadas', [
                'lottery_id' => $lottery->id,
                'lottery_name' => $lottery->name,
                'count' => count($pedreas),
            ]);
        }

        return $filled;
    }

    private function isNavidadLottery(Lottery $lottery): bool
    {
        $lottery->loadMissing('lotteryType');

        return optional($lottery->lotteryType)->identificador === 'N'
            || str_contains(mb_strtolower((string) $lottery->description), 'navidad')
            || str_contains(mb_strtolower((string) $lottery->name), '102/');
    }

    /**
     * Devuelve sorteos celebrados hace más de $hoursThreshold horas que aún no tienen resultados.
     *
     * @return Collection<int, Lottery>
     */
    public function getOverdueLotteriesWithoutResults(int $hoursThreshold = 24, int $lookbackDays = 30): Collection
    {
        $now = now();
        $minDate = $now->copy()->subDays($lookbackDays)->startOfDay();

        return Lottery::query()
            ->doesntHave('result')
            ->whereNotNull('draw_date')
            ->whereDate('draw_date', '>=', $minDate)
            ->whereDate('draw_date', '<=', $now->toDateString())
            ->orderByDesc('draw_date')
            ->get()
            ->filter(function (Lottery $lottery) use ($now, $hoursThreshold) {
                $drawAt = $this->resolveDrawDateTime($lottery);

                return $drawAt->copy()->addHours($hoursThreshold)->isPast();
            })
            ->values();
    }

    private function notifySuperAdminsIfOverdue24h(Lottery $lottery, Carbon $now, ?string $extraReason = null): void
    {
        $drawAt = $this->resolveDrawDateTime($lottery);
        if ($drawAt->copy()->addHours(24)->isFuture()) {
            return;
        }

        $cacheKey = "lottery_results_missing_24h_notified_{$lottery->id}";
        if (!Cache::add($cacheKey, true, now()->addDays(7))) {
            return;
        }

        $reason = $extraReason
            ? "Han pasado más de 24 horas sin poder obtener los resultados desde SELAE ({$extraReason})."
            : 'Han pasado más de 24 horas desde la celebración del sorteo sin obtener resultados desde SELAE.';

        Log::error('SyncLotteryResults: sorteo >24h sin resultados', [
            'lottery_id' => $lottery->id,
            'lottery_name' => $lottery->name,
            'reason' => $reason,
        ]);

        try {
            $emails = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->values();

            $panelUrl = route('lottery.show-results', $lottery->id);
            foreach ($emails as $email) {
                Mail::to($email)->send(new LotteryResultsMissingAlertMail($lottery, $panelUrl, $reason));
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar aviso >24h de resultados pendientes al SuperAdmin', [
                'lottery_id' => $lottery->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Sincroniza manualmente un sorteo concreto desde SELAE (o desde una URL personalizada).
     *
     * @return array{ok: bool, created: bool, message: string, data?: array<string, mixed>}
     */
    public function syncSingleLottery(Lottery $lottery, ?string $customApiUrl = null, ?int $actorUserId = null): array
    {
        $url = !empty($customApiUrl)
            ? html_entity_decode(trim($customApiUrl))
            : $this->buildSelaeUrlForDate($lottery->draw_date);

        $payload = $this->fetchSelaeJson($url);
        $matched = $this->matchLotteryFromSelaePayload($lottery, $payload);

        if (!$matched || empty($matched['primerPremio']['decimo'])) {
            return [
                'ok' => false,
                'created' => false,
                'message' => 'No se encontraron resultados publicados para el sorteo ' . $lottery->name . '.',
            ];
        }

        $existed = LotteryResult::where('lottery_id', $lottery->id)->exists();
        $this->upsertLotteryResult($lottery, $matched, $actorUserId);

        return [
            'ok' => true,
            'created' => !$existed,
            'message' => $existed ? 'Resultados actualizados exitosamente' : 'Resultados guardados exitosamente',
            'data' => $matched,
        ];
    }

    /**
     * Importa resultados pegando directamente el JSON obtenido desde el navegador en SELAE.
     *
     * @return array{ok: bool, created: bool, message: string, data?: array<string, mixed>}
     */
    public function importFromJsonPayload(Lottery $lottery, string $rawJson, ?int $actorUserId = null): array
    {
        $decoded = json_decode(trim($rawJson), true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return [
                'ok' => false,
                'created' => false,
                'message' => 'El texto pegado no es un JSON válido.',
            ];
        }

        $matched = $this->matchLotteryFromSelaePayload($lottery, $decoded);
        if (!$matched || empty($matched['primerPremio']['decimo'])) {
            return [
                'ok' => false,
                'created' => false,
                'message' => 'El JSON no contiene resultados válidos para el sorteo ' . $lottery->name . '.',
            ];
        }

        $existed = LotteryResult::where('lottery_id', $lottery->id)->exists();
        $this->upsertLotteryResult($lottery, $matched, $actorUserId);

        return [
            'ok' => true,
            'created' => !$existed,
            'message' => $existed ? 'Resultados actualizados desde JSON exitosamente' : 'Resultados importados desde JSON exitosamente',
            'data' => $matched,
        ];
    }

    /**
     * @return array<mixed>
     */
    public function fetchSelaeJson(string $url): array
    {
        $response = Http::withOptions(['verify' => config('app.http_verify_ssl')])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'es-ES,es;q=0.9,en;q=0.8',
                'Accept-Encoding' => 'gzip, deflate, br',
                'Connection' => 'keep-alive',
                'Upgrade-Insecure-Requests' => '1',
            ])
            ->timeout(30)
            ->get($url);

        if (!$response->successful()) {
            throw new \RuntimeException('Error al obtener datos de SELAE: HTTP ' . $response->status());
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function matchLotteryFromSelaePayload(Lottery $lottery, array $payload): ?array
    {
        // Si la respuesta ya es un objeto único de sorteo
        if (isset($payload['primerPremio'])) {
            return $payload;
        }

        $nameParts = explode('/', (string) $lottery->name);
        $lotteryNumSorteo = isset($nameParts[0]) ? ltrim($nameParts[0], '0') : '';

        foreach ($payload as $sorteo) {
            if (!is_array($sorteo)) {
                continue;
            }
            $jsonNumSorteo = isset($sorteo['num_sorteo']) ? ltrim((string) $sorteo['num_sorteo'], '0') : '';
            if ($lotteryNumSorteo !== '' && $jsonNumSorteo === $lotteryNumSorteo) {
                return $sorteo;
            }
        }

        return null;
    }

    public function upsertLotteryResult(Lottery $lottery, array $data, ?int $actorUserId = null): LotteryResult
    {
        $existing = LotteryResult::where('lottery_id', $lottery->id)->first();
        $existingPedreas = is_array($existing?->pedreas) ? $existing->pedreas : [];

        $pedreas = $this->resolvePedreasForNavidad($data, $existing ? $existingPedreas : null);

        $attributes = [
            'results_date' => now(),
            'is_published' => true,
            'primer_premio' => $data['primerPremio'] ?? null,
            'segundo_premio' => $data['segundoPremio'] ?? null,
            'terceros_premios' => $data['tercerosPremios'] ?? [],
            'cuartos_premios' => $data['cuartosPremios'] ?? [],
            'quintos_premios' => $data['quintosPremios'] ?? [],
            'extracciones_cinco_cifras' => $this->removeDuplicateExtractions($data['extraccionesDeCincoCifras'] ?? []),
            'extracciones_cuatro_cifras' => $data['extraccionesDeCuatroCifras'] ?? [],
            'extracciones_tres_cifras' => $data['extraccionesDeTresCifras'] ?? [],
            'extracciones_dos_cifras' => $data['extraccionesDeDosCifras'] ?? [],
            'reintegros' => $data['reintegros'] ?? [],
            'pedreas' => $pedreas,
        ];

        if (isset($data['premioEspecial']) && is_array($data['premioEspecial'])) {
            $attributes['premio_especial'] = $data['premioEspecial'];
        }

        if ($existing) {
            $existing->update($attributes);
            $result = $existing;
        } else {
            $attributes['lottery_id'] = $lottery->id;
            $result = LotteryResult::create($attributes);
        }

        // Intentar descargar y guardar el PDF de la lista oficial de SELAE sin bloquear el alta de resultados
        try {
            $this->downloadAndStoreOfficialListPdf($lottery, $result);
        } catch (\Throwable $e) {
            Log::warning('No se pudo descargar automáticamente el PDF de lista oficial', [
                'lottery_id' => $lottery->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Generar automáticamente borradores de escrutinio para las administraciones con reservas
        try {
            app(\App\Http\Controllers\LotteryScrutinyController::class)
                ->generateDraftScrutiniesForLottery($lottery, $actorUserId);
        } catch (\Throwable $e) {
            Log::warning('No se pudieron generar automáticamente los borradores de escrutinio', [
                'lottery_id' => $lottery->id,
                'error' => $e->getMessage(),
            ]);
        }

        NotifyLotteryResultsPublishedJob::dispatch((int) $lottery->id, $actorUserId);

        return $result;
    }

    /**
     * Construye la URL oficial de la lista PDF de SELAE (patrón SM_LISTAOFICIAL.A{YYYY}.S{SSS}.pdf).
     */
    public function buildOfficialListPdfUrl(Lottery $lottery): ?string
    {
        $parts = explode('/', trim((string) $lottery->name));
        $drawNumRaw = preg_replace('/\D/', '', (string) ($parts[0] ?? ''));
        if ($drawNumRaw === '') {
            return null;
        }

        $drawNum = str_pad($drawNumRaw, 3, '0', STR_PAD_LEFT);
        $year = $lottery->draw_date
            ? $lottery->draw_date->format('Y')
            : (isset($parts[1]) ? ('20' . substr(preg_replace('/\D/', '', $parts[1]), -2)) : date('Y'));

        $baseUrl = config('services.selae.official_list_base_url')
            ?: env('SELAE_OFFICIAL_LIST_BASE_URL', 'https://www.loteriasyapuestas.es/f/loterias/documentos/Loter%C3%ADa%20Nacional/listas%20de%20premios/SM_LISTAOFICIAL.A');

        return "{$baseUrl}{$year}.S{$drawNum}.pdf";
    }

    /**
     * Descarga el PDF oficial de SELAE y lo almacena localmente registrando la ruta en lottery_results.
     *
     * @return array{ok: bool, message: string, path?: string, url?: string}
     */
    public function downloadAndStoreOfficialListPdf(Lottery $lottery, ?LotteryResult $result = null): array
    {
        $result = $result ?: LotteryResult::where('lottery_id', $lottery->id)->first();
        if (!$result) {
            return ['ok' => false, 'message' => 'El sorteo aún no tiene registro de resultados.'];
        }

        $pdfUrl = $this->buildOfficialListPdfUrl($lottery);
        if (!$pdfUrl) {
            return ['ok' => false, 'message' => 'No se pudo determinar el número de sorteo para la lista oficial.'];
        }

        $response = Http::withOptions(['verify' => config('app.http_verify_ssl')])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'application/pdf,*/*',
                'Referer' => 'https://www.loteriasyapuestas.es/',
            ])
            ->timeout(30)
            ->get($pdfUrl);

        if (!$response->successful()) {
            $result->update(['official_list_pdf_url' => $pdfUrl]);

            return [
                'ok' => false,
                'message' => 'SELAE devolvió HTTP ' . $response->status() . ' al descargar la lista oficial.',
                'url' => $pdfUrl,
            ];
        }

        $body = $response->body();
        if (!str_starts_with($body, '%PDF')) {
            $result->update(['official_list_pdf_url' => $pdfUrl]);

            return [
                'ok' => false,
                'message' => 'La respuesta de SELAE no corresponde a un PDF válido.',
                'url' => $pdfUrl,
            ];
        }

        $filename = basename(parse_url($pdfUrl, PHP_URL_PATH) ?: "lista_oficial_{$lottery->id}.pdf");
        $relativePath = "official_lists/{$filename}";
        Storage::disk('public')->put($relativePath, $body);

        $result->update([
            'official_list_pdf_path' => $relativePath,
            'official_list_pdf_url' => $pdfUrl,
            'official_list_pdf_downloaded_at' => now(),
        ]);

        return [
            'ok' => true,
            'message' => 'Lista oficial PDF descargada y almacenada correctamente.',
            'path' => $relativePath,
            'url' => $pdfUrl,
        ];
    }

    /**
     * Guarda un PDF de lista oficial subido manualmente por el SuperAdmin.
     */
    public function storeUploadedOfficialListPdf(LotteryResult $result, string $binaryContent, string $originalName = 'lista_oficial.pdf'): string
    {
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName) ?: "lista_oficial_{$result->lottery_id}.pdf";
        if (!str_ends_with(strtolower($safeName), '.pdf')) {
            $safeName .= '.pdf';
        }
        $relativePath = "official_lists/lottery_{$result->lottery_id}_{$safeName}";
        Storage::disk('public')->put($relativePath, $binaryContent);

        $result->update([
            'official_list_pdf_path' => $relativePath,
            'official_list_pdf_url' => $result->official_list_pdf_url ?: $this->buildOfficialListPdfUrl($result->lottery),
            'official_list_pdf_downloaded_at' => now(),
        ]);

        return $relativePath;
    }

    private function resolveDrawDateTime(Lottery $lottery): Carbon
    {
        $dateStr = $lottery->draw_date->format('Y-m-d');
        $timeStr = $lottery->draw_time ? Carbon::parse($lottery->draw_time)->format('H:i:s') : '21:00:00';

        return Carbon::parse("{$dateStr} {$timeStr}");
    }

    private function shouldAttemptSyncNow(Lottery $lottery, Carbon $drawAt, Carbon $now): bool
    {
        $lastAttemptTs = Cache::get($this->attemptCacheKey($lottery->id));
        if (!$lastAttemptTs) {
            return true;
        }

        $minutesSinceDraw = max(0, $drawAt->diffInMinutes($now));
        $minutesSinceLastAttempt = Carbon::createFromTimestamp((int) $lastAttemptTs)->diffInMinutes($now);

        // Primeras 3h tras el sorteo: cada 15 min
        if ($minutesSinceDraw <= 180) {
            return $minutesSinceLastAttempt >= 14;
        }

        // Entre 3h y 24h: cada 2 horas
        if ($minutesSinceDraw <= 1440) {
            return $minutesSinceLastAttempt >= 115;
        }

        // Más de 24h (hasta 7 días): 1 vez al día
        return $minutesSinceLastAttempt >= 1430;
    }

    private function markSyncAttempt(int $lotteryId, Carbon $now): void
    {
        Cache::put($this->attemptCacheKey($lotteryId), $now->timestamp, now()->addDays(8));
    }

    private function attemptCacheKey(int $lotteryId): string
    {
        return "lottery_results_sync_last_attempt_{$lotteryId}";
    }

    /**
     * @param  array<int, mixed>|null  $existingPedreas
     * @return array<int, array<string, mixed>>
     */
    private function resolvePedreasForNavidad(array $data, ?array $existingPedreas): array
    {
        $existingPedreas = is_array($existingPedreas) ? $existingPedreas : [];
        if (($data['tipoSorteo'] ?? null) !== 'N') {
            return [];
        }

        $drawId = $data['id_sorteo'] ?? null;
        if (!$drawId) {
            return $existingPedreas;
        }

        $scrapingService = new NavidadScrapingService();
        $obtained = $scrapingService->obtainPedreas($drawId);
        if (empty($obtained['ok'])) {
            return $existingPedreas;
        }

        $formatted = $scrapingService->formatPedreasForSystem($obtained['pedreas']);
        $filtered = $this->filterPedreasExcludingMainPrizes($formatted, $data);

        return count($filtered) > 0 ? $filtered : $existingPedreas;
    }

    /**
     * @param  array<int, array<string, mixed>>  $pedreas
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function filterPedreasExcludingMainPrizes(array $pedreas, array $data): array
    {
        $main = [];
        foreach (['primerPremio', 'segundoPremio'] as $key) {
            if (!empty($data[$key]['decimo'])) {
                $main[] = \App\Services\Scrutiny\PrizeTaxService::padNumber($data[$key]['decimo']);
            }
        }
        foreach (['tercerosPremios', 'cuartosPremios', 'quintosPremios'] as $listKey) {
            if (!empty($data[$listKey]) && is_array($data[$listKey])) {
                foreach ($data[$listKey] as $item) {
                    if (!empty($item['decimo'])) {
                        $main[] = \App\Services\Scrutiny\PrizeTaxService::padNumber($item['decimo']);
                    }
                }
            }
        }

        $mainSet = array_flip($main);

        return array_values(array_filter($pedreas, function ($p) use ($mainSet) {
            $num = $p['decimo'] ?? $p['numero'] ?? null;
            if ($num === null || trim((string) $num) === '') {
                return true;
            }
            $padded = ctype_digit(trim((string) $num))
                ? \App\Services\Scrutiny\PrizeTaxService::padNumber($num)
                : trim((string) $num);

            return !isset($mainSet[$padded]);
        }));
    }

    /**
     * @param  array<int, mixed>  $extractions
     * @return array<int, mixed>
     */
    private function removeDuplicateExtractions(array $extractions): array
    {
        $unique = [];
        $seen = [];
        foreach ($extractions as $item) {
            $key = is_array($item) ? ($item['decimo'] ?? json_encode($item)) : (string) $item;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $item;
            }
        }

        return $unique;
    }
}
