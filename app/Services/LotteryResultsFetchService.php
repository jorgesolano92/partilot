<?php

namespace App\Services;

use App\Jobs\NotifyLotteryResultsPublishedJob;
use App\Models\Lottery;
use App\Models\LotteryResult;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class LotteryResultsFetchService
{
    /** @var array{ok: bool, warning: ?string, kept_existing: bool, count: int, sources: array}|null */
    private ?array $lastPedreasFetchMeta = null;

    public function buildApiUrl(Lottery $lottery): string
    {
        $ymd = $lottery->draw_date->format('Ymd');

        return 'https://www.loteriasyapuestas.es/servicios/buscadorSorteos'
            .'?game_id=LNAC&celebrados=true'
            ."&fechaInicioInclusiva={$ymd}&fechaFinInclusiva={$ymd}";
    }

    /**
     * Obtiene resultados SELAE para un sorteo y los crea/actualiza (publicados).
     *
     * @return array{
     *   success: bool,
     *   message: string,
     *   lottery_id: int,
     *   created?: bool,
     *   updated?: bool,
     *   skipped?: bool,
     *   data?: array,
     *   pedreas_meta?: array,
     *   http_status?: int
     * }
     */
    public function fetchAndPersist(Lottery $lottery, ?string $apiUrl = null, ?int $publisherUserId = null): array
    {
        $this->lastPedreasFetchMeta = null;
        $url = $apiUrl ? html_entity_decode($apiUrl) : $this->buildApiUrl($lottery);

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

        if (! $response->successful()) {
            return [
                'success' => false,
                'message' => 'Error al obtener datos de la API: '.$response->status(),
                'lottery_id' => (int) $lottery->id,
                'http_status' => $response->status(),
            ];
        }

        $data = $response->json();
        $filteredData = $this->matchSorteoPayload($lottery, is_array($data) ? $data : []);

        if (! $filteredData || ! isset($filteredData['primerPremio']['decimo'])) {
            return [
                'success' => false,
                'message' => 'No se encontraron resultados para el sorteo número '.$lottery->name,
                'lottery_id' => (int) $lottery->id,
                'skipped' => true,
            ];
        }

        $existingResult = LotteryResult::where('lottery_id', $lottery->id)->first();
        $created = false;
        $updated = false;

        if ($existingResult) {
            Log::info("Actualizando resultados para sorteo: {$lottery->name} (ID: {$lottery->id})");
            $this->updateLotteryResult($existingResult, $filteredData, $publisherUserId);
            $message = 'Resultados actualizados exitosamente';
            $updated = true;
        } else {
            Log::info("Creando nuevos resultados para sorteo: {$lottery->name} (ID: {$lottery->id})");
            $this->createLotteryResult($lottery, $filteredData, $publisherUserId);
            $message = 'Resultados guardados exitosamente';
            $created = true;
        }

        $savedResult = LotteryResult::where('lottery_id', $lottery->id)->first();
        $responseData = $filteredData;

        if (isset($responseData['extraccionesDeCincoCifras'])) {
            $responseData['extraccionesDeCincoCifras'] = $this->removeDuplicateExtractions(
                $responseData['extraccionesDeCincoCifras']
            );
        }

        $pedreasMeta = $this->lastPedreasFetchMeta ?? [
            'ok' => true,
            'warning' => null,
            'kept_existing' => false,
            'count' => 0,
            'sources' => [],
        ];

        if ($savedResult && ! empty($savedResult->pedreas)) {
            $responseData['pedreas'] = $savedResult->pedreas;
            $pedreasMeta['count'] = count($savedResult->pedreas);
        }

        if (! empty($pedreasMeta['warning'])) {
            $message .= '. '.$pedreasMeta['warning'];
        }

        return [
            'success' => true,
            'message' => $message,
            'lottery_id' => (int) $lottery->id,
            'created' => $created,
            'updated' => $updated,
            'data' => $responseData,
            'pedreas_meta' => $pedreasMeta,
        ];
    }

    /**
     * Procesa sorteos con fecha pasada sin resultado usable.
     *
     * @return array{processed: int, created: int, updated: int, skipped: int, failed: int, items: list<array>}
     */
    public function fetchPendingPastLotteries(
        int $limit = 20,
        bool $dryRun = false,
        ?int $lotteryId = null,
        int $pauseMs = 750,
        int $sinceDays = 14
    ): array {
        $today = Carbon::now('Europe/Madrid')->startOfDay();
        // Por defecto solo ventana reciente: evita rellenar histórico antiguo y spamear notificaciones.
        $since = $today->copy()->subDays(max(1, $sinceDays))->toDateString();

        $query = Lottery::query()
            ->whereNotNull('draw_date')
            ->whereDate('draw_date', '<', $today->toDateString())
            ->whereDate('draw_date', '>=', $since)
            ->where(function ($q) {
                $q->whereDoesntHave('result')
                    ->orWhereHas('result', fn ($rq) => $rq->whereNull('primer_premio'));
            })
            ->orderBy('draw_date', 'asc')
            ->orderBy('id', 'asc');

        if ($lotteryId) {
            // Un ID concreto ignora la ventana de días (útil para catch-up manual).
            $query = Lottery::query()->where('id', $lotteryId);
        }

        $lotteries = $query->limit(max(1, $limit))->get();

        $stats = [
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'items' => [],
        ];

        foreach ($lotteries as $lottery) {
            $stats['processed']++;

            if ($dryRun) {
                $stats['skipped']++;
                $stats['items'][] = [
                    'lottery_id' => $lottery->id,
                    'name' => $lottery->name,
                    'draw_date' => optional($lottery->draw_date)->toDateString(),
                    'status' => 'dry-run',
                    'message' => 'Simulado: se consultaría '.$this->buildApiUrl($lottery),
                ];
                continue;
            }

            try {
                $result = $this->fetchAndPersist($lottery, null, null);
                $status = 'ok';
                if (! ($result['success'] ?? false)) {
                    if (! empty($result['skipped'])) {
                        $stats['skipped']++;
                        $status = 'skipped';
                    } else {
                        $stats['failed']++;
                        $status = 'failed';
                    }
                } else {
                    if (! empty($result['created'])) {
                        $stats['created']++;
                        $status = 'created';
                    } elseif (! empty($result['updated'])) {
                        $stats['updated']++;
                        $status = 'updated';
                    }
                }

                $stats['items'][] = [
                    'lottery_id' => $lottery->id,
                    'name' => $lottery->name,
                    'draw_date' => optional($lottery->draw_date)->toDateString(),
                    'status' => $status,
                    'message' => $result['message'] ?? '',
                ];
            } catch (\Throwable $e) {
                $stats['failed']++;
                Log::error('sipart:fetch-lottery-results error', [
                    'lottery_id' => $lottery->id,
                    'error' => $e->getMessage(),
                ]);
                $stats['items'][] = [
                    'lottery_id' => $lottery->id,
                    'name' => $lottery->name,
                    'draw_date' => optional($lottery->draw_date)->toDateString(),
                    'status' => 'failed',
                    'message' => $e->getMessage(),
                ];
            }

            if ($pauseMs > 0) {
                usleep($pauseMs * 1000);
            }
        }

        return $stats;
    }

    /**
     * @param  list<array<string, mixed>>  $data
     * @return array<string, mixed>|null
     */
    private function matchSorteoPayload(Lottery $lottery, array $data): ?array
    {
        $nameParts = explode('/', (string) $lottery->name);
        $lotteryNumSorteo = isset($nameParts[0]) ? ltrim($nameParts[0], '0') : '';

        Log::info("Buscando sorteo - Lottery name: {$lottery->name}, Num sorteo extraído: {$lotteryNumSorteo}");
        Log::info('Total sorteos en respuesta: '.count($data));

        foreach ($data as $sorteo) {
            if (! is_array($sorteo)) {
                continue;
            }
            $jsonNumSorteo = isset($sorteo['num_sorteo']) ? ltrim((string) $sorteo['num_sorteo'], '0') : '';
            Log::info("Comparando - JSON num_sorteo: '{$jsonNumSorteo}' vs Lottery num_sorteo: '{$lotteryNumSorteo}'");
            if ($jsonNumSorteo == $lotteryNumSorteo) {
                Log::info("¡Sorteo encontrado! num_sorteo: {$jsonNumSorteo}");

                return $sorteo;
            }
        }

        return null;
    }

    private function createLotteryResult(Lottery $lottery, array $data, ?int $publisherUserId = null): void
    {
        $resultData = [
            'lottery_id' => $lottery->id,
            'results_date' => now(),
            'is_published' => true,
        ];

        if (isset($data['premioEspecial']) && is_array($data['premioEspecial'])) {
            $resultData['premio_especial'] = $data['premioEspecial'];
        }

        $resultData['primer_premio'] = $data['primerPremio'] ?? null;
        $resultData['segundo_premio'] = $data['segundoPremio'] ?? null;
        $resultData['terceros_premios'] = $data['tercerosPremios'] ?? [];
        $resultData['cuartos_premios'] = $data['cuartosPremios'] ?? [];
        $resultData['quintos_premios'] = $data['quintosPremios'] ?? [];
        $resultData['extracciones_cinco_cifras'] = $this->removeDuplicateExtractions($data['extraccionesDeCincoCifras'] ?? []);
        $resultData['extracciones_cuatro_cifras'] = $data['extraccionesDeCuatroCifras'] ?? [];
        $resultData['extracciones_tres_cifras'] = $data['extraccionesDeTresCifras'] ?? [];
        $resultData['extracciones_dos_cifras'] = $data['extraccionesDeDosCifras'] ?? [];
        $resultData['reintegros'] = $data['reintegros'] ?? [];
        $resultData['pedreas'] = $this->resolvePedreasForNavidad($data, null);

        LotteryResult::create($resultData);

        NotifyLotteryResultsPublishedJob::dispatch($lottery->id, $publisherUserId);
    }

    private function updateLotteryResult(LotteryResult $result, array $data, ?int $publisherUserId = null): void
    {
        $updateData = [
            'results_date' => now(),
            'is_published' => true,
        ];

        if (isset($data['premioEspecial']) && is_array($data['premioEspecial'])) {
            $updateData['premio_especial'] = $data['premioEspecial'];
        }

        $updateData['primer_premio'] = $data['primerPremio'] ?? null;
        $updateData['segundo_premio'] = $data['segundoPremio'] ?? null;
        $updateData['terceros_premios'] = $data['tercerosPremios'] ?? [];
        $updateData['cuartos_premios'] = $data['cuartosPremios'] ?? [];
        $updateData['quintos_premios'] = $data['quintosPremios'] ?? [];
        $updateData['extracciones_cinco_cifras'] = $this->removeDuplicateExtractions($data['extraccionesDeCincoCifras'] ?? []);
        $updateData['extracciones_cuatro_cifras'] = $data['extraccionesDeCuatroCifras'] ?? [];
        $updateData['extracciones_tres_cifras'] = $data['extraccionesDeTresCifras'] ?? [];
        $updateData['extracciones_dos_cifras'] = $data['extraccionesDeDosCifras'] ?? [];
        $updateData['reintegros'] = $data['reintegros'] ?? [];
        $updateData['pedreas'] = $this->resolvePedreasForNavidad($data, $result->pedreas ?? []);

        $result->update($updateData);

        NotifyLotteryResultsPublishedJob::dispatch((int) $result->lottery_id, $publisherUserId);
    }

    /**
     * @param  array<int, mixed>|null  $existingPedreas
     * @return array<int, array<string, mixed>>
     */
    private function resolvePedreasForNavidad(array $data, ?array $existingPedreas): array
    {
        $existingPedreas = is_array($existingPedreas) ? $existingPedreas : [];

        if (($data['tipoSorteo'] ?? null) !== 'N') {
            $this->lastPedreasFetchMeta = [
                'ok' => true,
                'warning' => null,
                'kept_existing' => false,
                'count' => 0,
                'sources' => [],
            ];

            return [];
        }

        Log::info('Sorteo de Navidad detectado, obteniendo pedreas...');

        $drawId = $data['id_sorteo'] ?? null;
        if (! $drawId) {
            $warning = 'No se encontró id_sorteo para obtener pedreas.';
            Log::warning($warning);
            $this->lastPedreasFetchMeta = [
                'ok' => false,
                'warning' => $this->pedreasWarningMessage($warning, count($existingPedreas) > 0, []),
                'kept_existing' => count($existingPedreas) > 0,
                'count' => count($existingPedreas),
                'sources' => [],
            ];

            return $existingPedreas;
        }

        $scrapingService = new NavidadScrapingService();
        $obtained = $scrapingService->obtainPedreas($drawId);

        if (! $obtained['ok']) {
            $this->lastPedreasFetchMeta = [
                'ok' => false,
                'warning' => $this->pedreasWarningMessage(
                    $obtained['error'] ?? 'No se pudieron obtener pedreas',
                    count($existingPedreas) > 0,
                    $obtained['sources'] ?? []
                ),
                'kept_existing' => count($existingPedreas) > 0,
                'count' => count($existingPedreas),
                'sources' => $obtained['sources'] ?? [],
            ];
            Log::error('Error obteniendo pedreas para sorteo de Navidad: '.($obtained['error'] ?? 'desconocido'));

            return $existingPedreas;
        }

        $formattedPedreas = $scrapingService->formatPedreasForSystem($obtained['pedreas']);
        $filteredPedreas = $this->filterPedreasExcludingMainPrizes($formattedPedreas, $data);

        if (count($filteredPedreas) === 0) {
            $this->lastPedreasFetchMeta = [
                'ok' => false,
                'warning' => $this->pedreasWarningMessage(
                    'El servicio oficial no devolvió pedreas válidas tras filtrar premios principales.',
                    count($existingPedreas) > 0,
                    $obtained['sources'] ?? []
                ),
                'kept_existing' => count($existingPedreas) > 0,
                'count' => count($existingPedreas),
                'sources' => $obtained['sources'] ?? [],
            ];

            return $existingPedreas;
        }

        Log::info("Pedreas obtenidas para sorteo de Navidad $drawId: ".count($filteredPedreas).' (filtradas de '.count($formattedPedreas).')');

        $this->lastPedreasFetchMeta = [
            'ok' => true,
            'warning' => null,
            'kept_existing' => false,
            'count' => count($filteredPedreas),
            'sources' => $obtained['sources'] ?? [],
        ];

        return $filteredPedreas;
    }

    private function pedreasWarningMessage(string $error, bool $keptExisting, array $sources): string
    {
        $msg = 'No se pudieron actualizar las pedreas automáticamente: '.$error;
        if ($keptExisting) {
            $msg .= ' Se han conservado las pedreas ya guardadas.';
        } else {
            $msg .= ' Este sorteo de Navidad aún no tiene pedreas; el escrutinio no podrá liquidarlas hasta cargarlas.';
        }

        if (! empty($sources['pedreas_url']) || ! empty($sources['tablas_url'])) {
            $msg .= ' Fuente: comprobador oficial de premios SELAE.';
        }

        return $msg;
    }

    /**
     * @param  list<array<string, mixed>>  $pedreas
     * @return list<array<string, mixed>>
     */
    private function filterPedreasExcludingMainPrizes(array $pedreas, array $data): array
    {
        $mainPrizeNumbers = [];

        if (isset($data['primerPremio']['decimo'])) {
            $mainPrizeNumbers[] = $data['primerPremio']['decimo'];
        }
        if (isset($data['segundoPremio']['decimo'])) {
            $mainPrizeNumbers[] = $data['segundoPremio']['decimo'];
        }
        foreach (['tercerosPremios', 'cuartosPremios', 'quintosPremios'] as $key) {
            if (! empty($data[$key]) && is_array($data[$key])) {
                foreach ($data[$key] as $row) {
                    if (isset($row['decimo'])) {
                        $mainPrizeNumbers[] = $row['decimo'];
                    }
                }
            }
        }

        $filteredPedreas = [];
        foreach ($pedreas as $pedrea) {
            if (! in_array($pedrea['decimo'] ?? null, $mainPrizeNumbers, true)) {
                $filteredPedreas[] = $pedrea;
            }
        }

        Log::info('Números de premios principales excluidos: '.implode(', ', $mainPrizeNumbers));

        return $filteredPedreas;
    }

    /**
     * @param  mixed  $extractions
     * @return list<array<string, mixed>>
     */
    private function removeDuplicateExtractions($extractions): array
    {
        if (! is_array($extractions) || empty($extractions)) {
            return [];
        }

        $unique = [];
        $seen = [];

        foreach ($extractions as $extraction) {
            if (isset($extraction['decimo'])) {
                $decimo = $extraction['decimo'];
                if (! in_array($decimo, $seen, true)) {
                    $unique[] = $extraction;
                    $seen[] = $decimo;
                }
            }
        }

        Log::info('Extracciones filtradas: '.count($extractions).' -> '.count($unique).' (eliminados '.(count($extractions) - count($unique)).' duplicados)');

        return $unique;
    }
}
