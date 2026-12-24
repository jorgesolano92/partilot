<?php

namespace App\Http\Controllers;

use App\Models\Lottery;
use App\Models\LotteryResult;
use App\Models\Administration;
use App\Models\Entity;
use App\Models\Reserve;
use App\Mail\ScrutinyResultModifiedAlertMail;
use App\Models\AdministrationLotteryScrutiny;
use App\Models\ScrutinyDetailedResult;
use App\Models\ScrutinyResultAuditLog;
use App\Models\User;
use App\Services\EntityLotteryPrizePaymentService;
use App\Services\EntityLotteryPrizeService;
use App\Services\Scrutiny\LotteryPrizeCalculator;
use App\Services\Scrutiny\PrizeTaxService;
use App\Models\ScrutinyEntityResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Models\Participation;
use App\Models\Set;
use App\Models\Devolution;
use Barryvdh\DomPDF\Facade\Pdf;

class LotteryScrutinyController extends Controller
{
    /**
     * Entidades de la administración que, en liquidación, declararon el décimo del premio especial.
     *
     * @return array<int, array{entity_id:int,entity_name:?string,numero:mixed,serie:mixed,fraccion:mixed,importe:mixed,devolution_id:int}>
     */
    private function specialPrizeHintsByEntity(int $lotteryId, int $administrationId): array
    {
        $lottery = Lottery::with(['result', 'lotteryType'])->find($lotteryId);
        $pe = is_array($lottery?->result?->premio_especial) ? $lottery->result->premio_especial : [];
        $pp = is_array($lottery?->result?->primer_premio) ? $lottery->result->primer_premio : [];

        $resultSerie = ! empty($pe['serie']) ? (int) $pe['serie'] : (! empty($pp['serie']) ? (int) $pp['serie'] : 0);
        $resultFraccion = ! empty($pe['fraccion']) ? (int) $pe['fraccion'] : (! empty($pp['fraccion']) ? (int) $pp['fraccion'] : 0);
        $resultNumero = $pe['numero'] ?? $pe['decimo'] ?? $pp['numero'] ?? $pp['decimo'] ?? null;

        // Importe adicional oficial del premio especial a fracción/serie (sin duplicar el 1.º premio)
        $configAdditionalImporte = 0.0;
        if ($lottery) {
            $calculator = app(LotteryPrizeCalculator::class);
            $configAdditionalImporte = (float) $calculator->amount('premioFraccionSeriePrimerPremio', $lottery->getLotteryTypeIdentifier());
        }

        $devolutions = Devolution::query()
            ->with(['entity:id,name,administration_id'])
            ->where('lottery_id', $lotteryId)
            ->whereNotNull('special_prize_settlement')
            ->whereHas('entity', function ($q) use ($administrationId) {
                $q->where('administration_id', $administrationId);
            })
            ->orderByDesc('id')
            ->get();

        $hints = [];
        foreach ($devolutions as $devolution) {
            $sp = $devolution->special_prize_settlement;
            if (! is_array($sp)) {
                continue;
            }

            $holdsWinning = ! empty($sp['entity_holds_winning_fraction']);
            if (! $holdsWinning && $resultSerie > 0 && $resultFraccion > 0 && is_array($sp['assignments'] ?? null)) {
                foreach ($sp['assignments'] as $assignment) {
                    $aSerie = (int) ($assignment['serie'] ?? 0);
                    $aFractions = is_array($assignment['fractions'] ?? null)
                        ? array_map('intval', $assignment['fractions'])
                        : (isset($assignment['fraccion']) ? [(int) $assignment['fraccion']] : []);
                    if ($aSerie === $resultSerie && in_array($resultFraccion, $aFractions, true)) {
                        $holdsWinning = true;
                        break;
                    }
                }
            }

            if (! $holdsWinning) {
                continue;
            }

            $entityId = (int) $devolution->entity_id;
            if (isset($hints[$entityId])) {
                continue;
            }

            $rawImporte = $sp['premio_especial_importe'] ?? null;
            $effectiveAdditional = $configAdditionalImporte > 0.0
                ? $configAdditionalImporte
                : (is_numeric($rawImporte) ? (float) $rawImporte : 0.0);

            $hints[$entityId] = [
                'entity_id' => $entityId,
                'entity_name' => $devolution->entity?->name,
                'numero' => $sp['premio_especial_numero'] ?? $resultNumero,
                'serie' => $sp['premio_especial_serie'] ?? ($resultSerie ?: null),
                'fraccion' => $sp['premio_especial_fraccion'] ?? ($resultFraccion ?: null),
                'importe' => $effectiveAdditional > 0.0 ? $effectiveAdditional : $rawImporte,
                'devolution_id' => (int) $devolution->id,
            ];
        }

        return $hints;
    }

    private function lotteryHasSpecialPrizeWithSerieFraccion(Lottery $lottery): bool
    {
        $pe = $lottery->result?->premio_especial;
        if (! is_array($pe)) {
            return false;
        }

        return ! empty($pe['serie']) && ! empty($pe['fraccion']);
    }

    /**
     * Participaciones premiadas únicas de una entidad (máximo por set; no sumar
     * la misma participación una vez por cada categoría/número premiado).
     *
     * @param  array<int, array<string, mixed>>  $entityCategoryResults
     */
    private function countUniqueWinningParticipationsForEntity(array $entityCategoryResults): int
    {
        $maxPartsBySet = [];

        foreach ($entityCategoryResults as $categoryResult) {
            $decimosInfo = $categoryResult['decimos_info'] ?? [];
            foreach ($decimosInfo['sets_info'] ?? [] as $setInfo) {
                $setId = (int) ($setInfo['set_id'] ?? 0);
                $parts = (int) ($setInfo['participations_vendidas'] ?? 0);
                if ($setId > 0) {
                    $maxPartsBySet[$setId] = max($maxPartsBySet[$setId] ?? 0, $parts);
                }
            }
        }

        return (int) array_sum($maxPartsBySet);
    }

    /**
     * Participaciones premiadas únicas por set (no sumar la misma participación
     * una vez por cada número premiado de la reserva).
     *
     * @param  array<int|string, array<int, array<string, mixed>>>  $scrutinyResultsByEntity
     * @return array{winning: int, sold: int, non_winning: int, prize_amount: float}
     */
    private function summarizeParticipationCountsFromCategoryResults(
        array $scrutinyResultsByEntity,
        int $lotteryId,
        int $administrationId
    ): array {
        $maxPartsBySet = [];
        $prizeAmount = 0.0;

        foreach ($scrutinyResultsByEntity as $entityResults) {
            foreach ($entityResults as $categoryResult) {
                $decimosInfo = $categoryResult['decimos_info'] ?? [];
                $premioPorDecimo = (float) ($categoryResult['total_prize'] ?? 0);
                $ticketPrice = (float) ($decimosInfo['ticket_price'] ?? 0);

                foreach ($decimosInfo['sets_info'] ?? [] as $setInfo) {
                    $setId = (int) ($setInfo['set_id'] ?? 0);
                    $parts = (int) ($setInfo['participations_vendidas'] ?? 0);
                    if ($setId > 0) {
                        $maxPartsBySet[$setId] = max($maxPartsBySet[$setId] ?? 0, $parts);
                    }

                    $importeJugado = (float) ($setInfo['importe_jugado'] ?? 0);
                    if ($ticketPrice > 0 && $importeJugado > 0 && $parts > 0) {
                        $prizeAmount += ($premioPorDecimo * ($importeJugado / $ticketPrice)) * $parts;
                    }
                }
            }
        }

        $winning = (int) array_sum($maxPartsBySet);
        $sold = (int) Participation::query()
            ->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->whereHas('entity', fn ($q) => $q->where('administration_id', $administrationId))
            ->soldForScrutiny()
            ->count();

        return [
            'winning' => $winning,
            'sold' => $sold,
            'non_winning' => max(0, $sold - $winning),
            'prize_amount' => $prizeAmount,
        ];
    }

    /**
     * Misma lógica a partir de filas ya guardadas en scrutiny_detailed_results.
     *
     * @return array{winning: int, sold: int, non_winning: int, prize_amount: float}
     */
    private function summarizeParticipationCountsFromDetailedResults(
        AdministrationLotteryScrutiny $scrutiny,
        int $lotteryId,
        int $administrationId
    ): array {
        $maxPartsBySet = [];
        $prizeAmount = 0.0;

        foreach ($scrutiny->detailedResults as $result) {
            $setId = (int) ($result->set_id ?? 0);
            $parts = (int) ($result->total_participations ?? 0);
            if ($setId > 0) {
                $maxPartsBySet[$setId] = max($maxPartsBySet[$setId] ?? 0, $parts);
            }
            $prizeAmount += (float) ($result->premio_total ?? 0);
        }

        $winning = (int) array_sum($maxPartsBySet);
        $sold = (int) Participation::query()
            ->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->whereHas('entity', fn ($q) => $q->where('administration_id', $administrationId))
            ->soldForScrutiny()
            ->count();

        return [
            'winning' => $winning,
            'sold' => $sold,
            'non_winning' => max(0, $sold - $winning),
            'prize_amount' => $prizeAmount,
        ];
    }

    /**
     * Mostrar el formulario de escrutinio para una administración específica
     * Incluye tanto el escrutinio normal como el escrutinio por categoría
     */
    public function show($lotteryId)
    {
        $lottery = Lottery::with(['lotteryType', 'result'])->findOrFail($lotteryId);
        
        // Verificar que hay una administración seleccionada
        $administrationId = session('selected_administration.id');
        if (!$administrationId) {
            return redirect()->route('lottery.administrations')
                ->with('error', 'Debe seleccionar una administración primero');
        }

        $administration = Administration::forUser(auth()->user())->findOrFail($administrationId);

        // Verificar que el sorteo tiene resultados
        if (!$lottery->result) {
            return redirect()->route('lottery.results')
                ->with('error', 'Este sorteo aún no tiene resultados publicados');
        }

        // Verificar si ya existe un escrutinio para esta administración
        $existingScrutiny = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
            ->where('lottery_id', $lotteryId)
            ->first();

        if ($existingScrutiny && $existingScrutiny->is_saved) {
            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                ->with('info', 'Este sorteo ya ha sido escrutado y confirmado para esta administración');
        }

        // Obtener entidades de la administración que tienen reservas para este sorteo
        $entitiesWithReserves = Entity::forUser(auth()->user())
            ->where('administration_id', $administrationId)
            ->whereHas('reserves', function ($query) use ($lotteryId) {
                $query->where('lottery_id', $lotteryId)
                      ->where('status', 1); // Solo reservas confirmadas
            })
            ->get();

        if ($entitiesWithReserves->isEmpty()) {
            return redirect()->route('lottery.results')
                ->with('warning', 'No hay entidades con reservas confirmadas para este sorteo en la administración seleccionada');
        }

        // Paso 1: mostrar resultados oficiales cargados (solo campos rellenados) para revisión antes del resumen
        $existingSummary = is_array($existingScrutiny?->scrutiny_summary) ? $existingScrutiny->scrutiny_summary : [];
        $overrides = is_array($existingSummary['admin_result_overrides'] ?? null) ? $existingSummary['admin_result_overrides'] : [];
        $fields = $this->extractResultFieldsFromModel($lottery->result);
        foreach ($overrides as $k => $val) {
            if (array_key_exists($k, $fields) || $val !== '') {
                $fields[$k] = $val;
            }
        }
        $pedreasCount = ! empty($fields['pedrea'])
            ? count(array_filter(array_map('trim', explode('-', (string) $fields['pedrea']))))
            : 0;

        return view('lottery.scrutiny_review_results', compact(
            'lottery',
            'administration',
            'fields',
            'pedreasCount'
        ));
    }

    /**
     * Paso 1 -> Paso 2: guarda overrides locales de resultados para esta administración,
     * recalcula el borrador de escrutinio en memoria (sin alterar lottery_results global) y muestra el resumen.
     */
    public function reviewNext(Request $request, $lotteryId)
    {
        $lottery = Lottery::with(['lotteryType', 'result'])->findOrFail($lotteryId);
        $administrationId = session('selected_administration.id');

        if (! $administrationId) {
            return redirect()->route('lottery.administrations')
                ->with('error', 'Debe seleccionar una administración primero');
        }

        Administration::forUser(auth()->user())->findOrFail($administrationId);

        if (! $lottery->result) {
            return redirect()->route('lottery.results')
                ->with('error', 'Este sorteo aún no tiene resultados');
        }

        $prizePaymentService = app(EntityLotteryPrizePaymentService::class);
        $blockedMessage = $prizePaymentService->administrationScrutinyBlockedMessage((int) $administrationId, (int) $lotteryId);
        if ($blockedMessage !== null) {
            return redirect()->route('lottery.scrutiny', $lotteryId)
                ->with('error', $blockedMessage);
        }

        $existingSaved = AdministrationLotteryScrutiny::where('administration_id', (int) $administrationId)
            ->where('lottery_id', (int) $lotteryId)
            ->where('is_saved', true)
            ->exists();
        if ($existingSaved) {
            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                ->with('info', 'Este escrutinio ya está guardado y bloqueado; no puede reprocesarse.');
        }

        $originalFields = $this->extractResultFieldsFromModel($lottery->result);
        $submittedFields = [];
        foreach (array_keys($this->resultFieldLabels()) as $key) {
            if ($request->has($key)) {
                $submittedFields[$key] = trim((string) $request->input($key, ''));
            }
        }

        $resultChanges = $this->computeResultFieldDiffs($originalFields, $submittedFields);
        $effectiveResult = $this->applyResultOverridesToModel($lottery->result, $submittedFields);
        $lottery->setRelation('result', $effectiveResult);

        try {
            DB::beginTransaction();

            $scrutiny = $this->runScrutiny($lottery, (int) $administrationId, [
                'scrutiny_date' => now(),
                'is_scrutinized' => true,
                'scrutinized_by' => Auth::id(),
            ]);

            DB::commit();

            $scrutiny->refresh();
            $summary = is_array($scrutiny->scrutiny_summary) ? $scrutiny->scrutiny_summary : [];
            if ($resultChanges !== []) {
                $summary['admin_result_overrides'] = $submittedFields;
                $summary['admin_result_changes'] = $resultChanges;
            } else {
                unset($summary['admin_result_overrides'], $summary['admin_result_changes']);
            }
            $scrutiny->update(['scrutiny_summary' => $summary]);

            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error en reviewNext de escrutinio: ' . $e->getMessage());

            return redirect()->back()
                ->with('error', 'Error al calcular el escrutinio: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Cancela la revisión/borrador en curso sin confirmar el escrutinio.
     */
    public function cancelDraft(Request $request, $lotteryId)
    {
        $administrationId = session('selected_administration.id');
        if ($administrationId) {
            $scrutiny = AdministrationLotteryScrutiny::where('administration_id', (int) $administrationId)
                ->where('lottery_id', (int) $lotteryId)
                ->first();

            if ($scrutiny && ! $scrutiny->is_saved) {
                $summary = is_array($scrutiny->scrutiny_summary) ? $scrutiny->scrutiny_summary : [];
                unset($summary['admin_result_overrides'], $summary['admin_result_changes']);
                $scrutiny->update(['scrutiny_summary' => $summary]);
            }
        }

        return redirect()->route('lottery.results')
            ->with('info', 'Escrutinio cancelado. No se ha confirmado ningún cambio.');
    }

    /** @return array<string, string> */
    private function resultFieldLabels(): array
    {
        return [
            'premio_especial' => 'Premio Especial',
            'primer_premio' => 'Primer Premio',
            'primer_premio_serie' => 'Serie (1.º Premio)',
            'primer_premio_fraccion' => 'Fracción (1.º Premio)',
            'reintegros' => 'Reintegros',
            'segundo_premio' => 'Segundo Premio',
            'terceros_premios' => 'Terceros Premios',
            'cuartos_premios' => 'Cuartos Premios',
            'quintos_premios' => 'Quintos Premios',
            'extracciones_5_cifras' => 'Extracciones 5 cifras',
            'extracciones_4_cifras' => 'Extracciones 4 cifras',
            'extracciones_3_cifras' => 'Extracciones 3 cifras',
            'extracciones_2_cifras' => 'Extracciones 2 cifras',
            'pedrea' => 'Pedrea',
        ];
    }

    /** @return array<string, string> */
    private function extractResultFieldsFromModel(LotteryResult $result): array
    {
        $joinDecimos = static function ($items): string {
            if (! is_array($items) || $items === []) {
                return '';
            }
            $vals = [];
            foreach ($items as $item) {
                $d = is_array($item) ? (string) ($item['decimo'] ?? '') : (string) $item;
                $d = trim($d);
                if ($d !== '') {
                    $vals[] = $d;
                }
            }

            return implode('-', $vals);
        };

        $pe = is_array($result->premio_especial) ? $result->premio_especial : [];
        $pp = is_array($result->primer_premio) ? $result->primer_premio : [];
        $sp = is_array($result->segundo_premio) ? $result->segundo_premio : [];

        return [
            'premio_especial' => trim((string) ($pe['numero'] ?? $pe['decimo'] ?? '')),
            'primer_premio' => trim((string) ($pp['decimo'] ?? '')),
            'primer_premio_serie' => trim((string) ($pp['serie'] ?? '')),
            'primer_premio_fraccion' => trim((string) ($pp['fraccion'] ?? '')),
            'reintegros' => $joinDecimos($result->reintegros),
            'segundo_premio' => trim((string) ($sp['decimo'] ?? '')),
            'terceros_premios' => $joinDecimos($result->terceros_premios),
            'cuartos_premios' => $joinDecimos($result->cuartos_premios),
            'quintos_premios' => $joinDecimos($result->quintos_premios),
            'extracciones_5_cifras' => $joinDecimos($result->extracciones_cinco_cifras),
            'extracciones_4_cifras' => $joinDecimos($result->extracciones_cuatro_cifras),
            'extracciones_3_cifras' => $joinDecimos($result->extracciones_tres_cifras),
            'extracciones_2_cifras' => $joinDecimos($result->extracciones_dos_cifras),
            'pedrea' => $joinDecimos($result->pedreas),
        ];
    }

    /**
     * @param  array<string, string>  $original
     * @param  array<string, string>  $submitted
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    private function computeResultFieldDiffs(array $original, array $submitted): array
    {
        $labels = $this->resultFieldLabels();
        $diffs = [];

        foreach ($submitted as $key => $newVal) {
            $oldVal = (string) ($original[$key] ?? '');
            if ($oldVal === $newVal) {
                continue;
            }
            if ($key === 'pedrea') {
                $oldArr = array_values(array_filter(array_map('trim', explode('-', $oldVal))));
                $newArr = array_values(array_filter(array_map('trim', explode('-', $newVal))));
                $added = array_values(array_diff($newArr, $oldArr));
                $removed = array_values(array_diff($oldArr, $newArr));
                $diffs[] = [
                    'field' => $key,
                    'label' => $labels[$key] ?? $key,
                    'old' => count($oldArr) . ' números' . ($removed !== [] ? ' (quitados: ' . implode(', ', array_slice($removed, 0, 5)) . (count($removed) > 5 ? '...' : '') . ')' : ''),
                    'new' => count($newArr) . ' números' . ($added !== [] ? ' (añadidos: ' . implode(', ', array_slice($added, 0, 5)) . (count($added) > 5 ? '...' : '') . ')' : ''),
                ];
                continue;
            }
            $diffs[] = [
                'field' => $key,
                'label' => $labels[$key] ?? $key,
                'old' => $oldVal !== '' ? $oldVal : '—',
                'new' => $newVal !== '' ? $newVal : '—',
            ];
        }

        return $diffs;
    }

    /** @param array<string, string> $submitted */
    private function applyResultOverridesToModel(LotteryResult $base, array $submitted): LotteryResult
    {
        $clone = $base->replicate();
        $clone->id = $base->id;

        $splitDecimos = static function (string $raw): array {
            $parts = array_values(array_filter(array_map('trim', explode('-', $raw))));

            return array_map(fn ($n) => ['decimo' => $n], $parts);
        };

        if (array_key_exists('premio_especial', $submitted)) {
            $clone->premio_especial = $submitted['premio_especial'] !== '' ? ['numero' => $submitted['premio_especial']] : null;
        }
        if (array_key_exists('primer_premio', $submitted) || array_key_exists('primer_premio_serie', $submitted) || array_key_exists('primer_premio_fraccion', $submitted)) {
            $pp = is_array($clone->primer_premio) ? $clone->primer_premio : [];
            if (array_key_exists('primer_premio', $submitted)) {
                $pp['decimo'] = $submitted['primer_premio'];
            }
            if (array_key_exists('primer_premio_serie', $submitted)) {
                if ($submitted['primer_premio_serie'] !== '') {
                    $pp['serie'] = $submitted['primer_premio_serie'];
                } else {
                    unset($pp['serie']);
                }
            }
            if (array_key_exists('primer_premio_fraccion', $submitted)) {
                if ($submitted['primer_premio_fraccion'] !== '') {
                    $pp['fraccion'] = $submitted['primer_premio_fraccion'];
                } else {
                    unset($pp['fraccion']);
                }
            }
            $clone->primer_premio = $pp;
        }
        if (array_key_exists('segundo_premio', $submitted)) {
            $clone->segundo_premio = $submitted['segundo_premio'] !== '' ? ['decimo' => $submitted['segundo_premio']] : null;
        }
        if (array_key_exists('reintegros', $submitted)) {
            $clone->reintegros = $splitDecimos($submitted['reintegros']);
        }
        if (array_key_exists('terceros_premios', $submitted)) {
            $clone->terceros_premios = $splitDecimos($submitted['terceros_premios']);
        }
        if (array_key_exists('cuartos_premios', $submitted)) {
            $clone->cuartos_premios = $splitDecimos($submitted['cuartos_premios']);
        }
        if (array_key_exists('quintos_premios', $submitted)) {
            $clone->quintos_premios = $splitDecimos($submitted['quintos_premios']);
        }
        if (array_key_exists('extracciones_5_cifras', $submitted)) {
            $clone->extracciones_cinco_cifras = $splitDecimos($submitted['extracciones_5_cifras']);
        }
        if (array_key_exists('extracciones_4_cifras', $submitted)) {
            $clone->extracciones_cuatro_cifras = $splitDecimos($submitted['extracciones_4_cifras']);
        }
        if (array_key_exists('extracciones_3_cifras', $submitted)) {
            $clone->extracciones_tres_cifras = $splitDecimos($submitted['extracciones_3_cifras']);
        }
        if (array_key_exists('extracciones_2_cifras', $submitted)) {
            $clone->extracciones_dos_cifras = $splitDecimos($submitted['extracciones_2_cifras']);
        }
        if (array_key_exists('pedrea', $submitted)) {
            $parts = array_values(array_filter(array_map('trim', explode('-', $submitted['pedrea']))));
            $clone->pedreas = array_map(fn ($n) => [
                'decimo' => str_pad((string) $n, 5, '0', STR_PAD_LEFT),
                'prize' => 1000,
                'tipo' => 'pedrea',
                'categoria' => 'Pedrea',
            ], $parts);
        }

        return $clone;
    }

    /**
     * Procesar y guardar el escrutinio
     */
    public function process(Request $request, $lotteryId)
    {
        $lottery = Lottery::with('result')->findOrFail($lotteryId);
        $administrationId = session('selected_administration.id');

        if (!$administrationId) {
            return redirect()->route('lottery.administrations')
                ->with('error', 'Debe seleccionar una administración primero');
        }

        if (!$lottery->result) {
            return redirect()->route('lottery.results')
                ->with('error', 'Este sorteo aún no tiene resultados');
        }

        $prizePaymentService = app(EntityLotteryPrizePaymentService::class);
        $blockedMessage = $prizePaymentService->administrationScrutinyBlockedMessage($administrationId, $lotteryId);
        if ($blockedMessage !== null) {
            return redirect()->route('lottery.scrutiny', $lotteryId)
                ->with('error', $blockedMessage);
        }

        $existingSaved = AdministrationLotteryScrutiny::where('administration_id', (int) $administrationId)
            ->where('lottery_id', (int) $lotteryId)
            ->where('is_saved', true)
            ->exists();
        if ($existingSaved) {
            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                ->with('info', 'Este escrutinio ya está guardado y bloqueado; no puede reprocesarse.');
        }

        try {
            DB::beginTransaction();

            $this->runScrutiny($lottery, (int) $administrationId, [
                'scrutiny_date' => now(),
                'is_scrutinized' => true,
                'scrutinized_by' => Auth::id(),
                'comments' => $request->input('comments'),
            ]);

            DB::commit();

            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                ->with('success', 'Escrutinio procesado exitosamente');

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error al procesar escrutinio: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            return redirect()->back()
                ->with('error', 'Error al procesar el escrutinio: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Calcula el escrutinio de una administración y regenera sus resultados detallados.
     * Debe llamarse dentro de una transacción.
     */
    public function runScrutiny(Lottery $lottery, int $administrationId, array $attributes = [], bool $bypassUserScope = false): AdministrationLotteryScrutiny
    {
        $lotteryId = $lottery->id;

        $entityQuery = ($bypassUserScope || !auth()->check())
            ? Entity::query()
            : Entity::forUser(auth()->user());

        $entitiesWithReserves = $entityQuery
            ->where('administration_id', $administrationId)
            ->whereHas('reserves', function ($query) use ($lottery) {
                $query->where('lottery_id', $lottery->id)
                      ->where('status', 1);
            })
            ->with(['reserves' => function ($query) use ($lottery) {
                $query->where('lottery_id', $lottery->id)
                      ->where('status', 1);
            }])
            ->get();

        $reservedNumbers = $this->getReservedNumbersForAdministration($administrationId, $lotteryId);
        $scrutinyResults = $this->calculateCategoryScrutiny($lottery, $reservedNumbers);
        $scrutinyResultsByEntity = $this->organizeResultsByEntity($scrutinyResults, $entitiesWithReserves, $lotteryId);

        $participationSummary = $this->summarizeParticipationCountsFromCategoryResults(
            $scrutinyResultsByEntity,
            (int) $lotteryId,
            (int) $administrationId
        );

        // Total de premios de los escrutinios guardados del resto de administraciones para este sorteo
        $totalOtherScrutinies = DB::table('scrutiny_detailed_results')
            ->join('administration_lottery_scrutinies', 'scrutiny_detailed_results.scrutiny_id', '=', 'administration_lottery_scrutinies.id')
            ->where('administration_lottery_scrutinies.lottery_id', $lotteryId)
            ->where('administration_lottery_scrutinies.administration_id', '!=', $administrationId)
            ->where('administration_lottery_scrutinies.is_saved', true)
            ->sum('scrutiny_detailed_results.premio_total');

        $existingLocked = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
            ->where('lottery_id', $lotteryId)
            ->lockForUpdate()
            ->first();

        if ($existingLocked && $existingLocked->is_saved) {
            throw new \RuntimeException('El escrutinio ya está guardado y no puede sobrescribirse.');
        }

        $scrutiny = AdministrationLotteryScrutiny::updateOrCreate([
            'administration_id' => $administrationId,
            'lottery_id' => $lotteryId
        ], array_merge([
            'lottery_result_id' => $lottery->result->id,
            'scrutiny_summary' => [
                'total_entities' => count($entitiesWithReserves),
                'total_sold_participations' => $participationSummary['sold'],
                'total_winning_participations' => $participationSummary['winning'],
                'total_non_winning_participations' => $participationSummary['non_winning'],
                'total_prize_amount' => $totalOtherScrutinies + $participationSummary['prize_amount'],
            ]
        ], $attributes));

        DB::table('scrutiny_detailed_results')->where('scrutiny_id', $scrutiny->id)->delete();
        $this->saveDetailedScrutinyResults($scrutiny, $scrutinyResultsByEntity, $lottery);

        $savedPrizeTotal = (float) DB::table('scrutiny_detailed_results')
            ->where('scrutiny_id', $scrutiny->id)
            ->sum('premio_total');
        $summaryPayload = $scrutiny->scrutiny_summary ?? [];
        $summaryPayload['total_prize_amount'] = round($totalOtherScrutinies + $savedPrizeTotal, 2);
        $scrutiny->update(['scrutiny_summary' => $summaryPayload]);

        return $scrutiny;
    }

    /**
     * Genera o actualiza automáticamente el borrador de escrutinio (is_scrutinized = true, is_saved = false)
     * para todas las administraciones con reservas confirmadas en el sorteo, respetando los ya confirmados.
     */
    public function generateDraftScrutiniesForLottery(Lottery $lottery, ?int $actorUserId = null): int
    {
        $lottery->loadMissing(['lotteryType', 'result']);
        if (!$lottery->result) {
            return 0;
        }

        $administrationIds = Entity::query()
            ->whereNotNull('administration_id')
            ->whereHas('reserves', function ($query) use ($lottery) {
                $query->where('lottery_id', $lottery->id)
                    ->where('status', 1);
            })
            ->distinct()
            ->pluck('administration_id');

        $generated = 0;
        foreach ($administrationIds as $administrationId) {
            $administrationId = (int) $administrationId;
            if ($administrationId <= 0) {
                continue;
            }

            $existing = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
                ->where('lottery_id', $lottery->id)
                ->first();

            // Nunca sobrescribir un escrutinio ya confirmado por la Administración
            if ($existing && $existing->is_saved) {
                continue;
            }

            DB::transaction(function () use ($lottery, $administrationId, $actorUserId) {
                $this->runScrutiny($lottery, $administrationId, [
                    'is_scrutinized' => true,
                    'scrutinized_at' => now(),
                    'scrutinized_by' => $actorUserId,
                    'is_saved' => false,
                ], true);
            });

            $generated++;
        }

        return $generated;
    }

    /**
     * Mostrar los resultados del escrutinio de una administración
     */
    public function showResults($lotteryId, $administrationId)
    {
        $lottery = Lottery::with(['lotteryType', 'result'])->findOrFail($lotteryId);
        $administration = Administration::forUser(auth()->user())->findOrFail($administrationId);

        $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
            ->where('lottery_id', $lotteryId)
            ->with(['detailedResults.entity', 'detailedResults.set', 'scrutinizedBy', 'savedBy'])
            ->firstOrFail();

        if (!$scrutiny->is_scrutinized) {
            return redirect()->route('lottery.scrutiny', $lotteryId)
                ->with('info', 'El escrutinio aún no ha sido completado');
        }

        // Recalcular resumen de participaciones (evita el doble conteo histórico por número).
        $participationSummary = $this->summarizeParticipationCountsFromDetailedResults(
            $scrutiny,
            (int) $lotteryId,
            (int) $administrationId
        );

        $totalAllScrutinies = DB::table('scrutiny_detailed_results')
            ->join('administration_lottery_scrutinies', 'scrutiny_detailed_results.scrutiny_id', '=', 'administration_lottery_scrutinies.id')
            ->where('administration_lottery_scrutinies.lottery_id', $lotteryId)
            ->where('administration_lottery_scrutinies.is_saved', true)
            ->sum('scrutiny_detailed_results.premio_total');

        $currentSummary = is_array($scrutiny->scrutiny_summary) ? $scrutiny->scrutiny_summary : [];
        $currentSummary['total_sold_participations'] = $participationSummary['sold'];
        $currentSummary['total_winning_participations'] = $participationSummary['winning'];
        $currentSummary['total_non_winning_participations'] = $participationSummary['non_winning'];
        $currentSummary['total_prize_amount'] = $totalAllScrutinies > 0
            ? $totalAllScrutinies
            : $participationSummary['prize_amount'];
        $scrutiny->scrutiny_summary = $currentSummary;
        $scrutiny->save();

        $specialPrizeHintsByEntity = $this->specialPrizeHintsByEntity((int) $lotteryId, (int) $administrationId);
        $lotteryHasSpecialPrize = $this->lotteryHasSpecialPrizeWithSerieFraccion($lottery);
        $participationCounts = [
            'sold' => $participationSummary['sold'],
            'winning' => $participationSummary['winning'],
            'non_winning' => $participationSummary['non_winning'],
        ];

        $setIds = $scrutiny->detailedResults->pluck('set_id')->filter()->unique()->values()->all();
        $paidCountBySetId = $setIds !== []
            ? Participation::query()
                ->whereIn('set_id', $setIds)
                ->where('status', 'pagada')
                ->selectRaw('set_id, COUNT(*) as total')
                ->groupBy('set_id')
                ->pluck('total', 'set_id')
                ->map(fn ($v) => (int) $v)
                ->all()
            : [];

        $taxService = app(PrizeTaxService::class);
        $ticketPrice = (float) ($lottery->ticket_price ?? 0);
        $taxByResultId = [];
        $totalsTax = ['gross' => 0.0, 'tax_withheld' => 0.0, 'net' => 0.0, 'paid_participations' => 0];
        $countedPaidSets = [];

        foreach ($scrutiny->detailedResults as $res) {
            $played = (float) ($res->set?->played_amount ?? 0);
            $partCount = (int) ($res->total_participations ?? 0);
            $partTax = $taxService->calculateForParticipation((float) $res->premio_por_participacion, $played, $ticketPrice);
            $lineTaxTotal = round($partTax['tax_withheld'] * $partCount, 2);
            $lineGrossTotal = round((float) $res->premio_total, 2);
            $lineNetTotal = round($lineGrossTotal - $lineTaxTotal, 2);

            $taxByResultId[$res->id] = [
                'part_tax' => $partTax['tax_withheld'],
                'part_net' => $partTax['net'],
                'total_tax' => $lineTaxTotal,
                'total_net' => $lineNetTotal,
                'has_tax' => $lineTaxTotal > 0.0,
            ];

            $totalsTax['gross'] += $lineGrossTotal;
            $totalsTax['tax_withheld'] += $lineTaxTotal;
            $totalsTax['net'] += $lineNetTotal;

            $sid = (int) ($res->set_id ?? 0);
            if ($sid > 0 && ! isset($countedPaidSets[$sid])) {
                $countedPaidSets[$sid] = true;
                $totalsTax['paid_participations'] += (int) ($paidCountBySetId[$sid] ?? 0);
            }
        }
        $totalsTax['gross'] = round($totalsTax['gross'], 2);
        $totalsTax['tax_withheld'] = round($totalsTax['tax_withheld'], 2);
        $totalsTax['net'] = round($totalsTax['net'], 2);

        $pendingResultChanges = is_array($currentSummary['admin_result_changes'] ?? null)
            ? $currentSummary['admin_result_changes']
            : [];

        return view('lottery.scrutiny_results', compact(
            'lottery',
            'administration',
            'scrutiny',
            'specialPrizeHintsByEntity',
            'lotteryHasSpecialPrize',
            'participationCounts',
            'paidCountBySetId',
            'taxByResultId',
            'totalsTax',
            'pendingResultChanges'
        ));
    }

    /**
     * PDF profesional del escrutinio (tabla completa, sin captura de pantalla).
     */
    public function downloadPdf($lotteryId, $administrationId)
    {
        $lottery = Lottery::with(['lotteryType', 'result'])->findOrFail($lotteryId);
        $administration = Administration::forUser(auth()->user())->findOrFail($administrationId);

        $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
            ->where('lottery_id', $lotteryId)
            ->with(['detailedResults.entity', 'detailedResults.set', 'scrutinizedBy', 'savedBy'])
            ->firstOrFail();

        if (! $scrutiny->is_scrutinized) {
            return redirect()->route('lottery.scrutiny', $lotteryId)
                ->with('info', 'El escrutinio aún no ha sido completado');
        }

        $specialPrizeHintsByEntity = $this->specialPrizeHintsByEntity((int) $lotteryId, (int) $administrationId);
        $lotteryHasSpecialPrize = $this->lotteryHasSpecialPrizeWithSerieFraccion($lottery);
        $payload = $this->buildScrutinyPdfPayload(
            $lottery,
            $scrutiny,
            $specialPrizeHintsByEntity
        );

        $safeName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string) $lottery->name) ?: 'sorteo';
        $filename = 'escrutinio_'.$safeName.'_admin'.$administrationId.'.pdf';

        $pdf = Pdf::loadView('lottery.scrutiny_pdf', array_merge($payload, [
            'lottery' => $lottery,
            'administration' => $administration,
            'scrutiny' => $scrutiny,
            'specialPrizeHintsByEntity' => $specialPrizeHintsByEntity,
            'lotteryHasSpecialPrize' => $lotteryHasSpecialPrize,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ]))->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    /**
     * @param  array<int, array<string, mixed>>  $specialPrizeHintsByEntity
     * @return array{entities: array<int, array<string, mixed>>, totals: array{premio_total: float, lineas: int, entidades: int}}
     */
    private function buildScrutinyPdfPayload(
        Lottery $lottery,
        AdministrationLotteryScrutiny $scrutiny,
        array $specialPrizeHintsByEntity
    ): array {
        $prizeService = app(EntityLotteryPrizeService::class);
        $taxService = app(PrizeTaxService::class);
        $ticketPrice = (float) ($lottery->ticket_price ?? 0);

        $setIds = $scrutiny->detailedResults->pluck('set_id')->filter()->unique()->values()->all();
        $paidCountBySetId = $setIds !== []
            ? Participation::query()
                ->whereIn('set_id', $setIds)
                ->where('status', 'pagada')
                ->selectRaw('set_id, COUNT(*) as total')
                ->groupBy('set_id')
                ->pluck('total', 'set_id')
                ->map(fn ($v) => (int) $v)
                ->all()
            : [];

        $entities = [];
        $totalPrize = 0.0;
        $totalTax = 0.0;
        $totalNet = 0.0;
        $totalLines = 0;
        $totalPaidGlobal = 0;
        $countedPaidSets = [];

        foreach ($scrutiny->detailedResults->groupBy('entity_id') as $entityId => $entityResults) {
            $entity = $entityResults->first()?->entity;
            if (! $entity) {
                continue;
            }

            $stats = $prizeService->participationStats($entity, $lottery);
            $entityPrize = (float) $entityResults->sum('premio_total');
            $entityTax = 0.0;
            $entityNet = 0.0;
            $totalPrize += $entityPrize;
            $lines = [];

            foreach ($entityResults as $result) {
                $decimos = (float) $result->total_decimos;
                if ($decimos <= 0) {
                    continue;
                }
                $set = $result->set;
                $isPhysical = $set && ((int) ($set->physical_participations ?? 0) > 0) && ((int) ($set->digital_participations ?? 0) <= 0);
                $isDigital = $set && ((int) ($set->digital_participations ?? 0) > 0) && ((int) ($set->physical_participations ?? 0) <= 0);

                $sid = (int) ($result->set_id ?? 0);
                $partTotal = (int) $result->total_participations;
                $paidInSet = $sid > 0 ? min($partTotal, (int) ($paidCountBySetId[$sid] ?? 0)) : 0;
                if ($sid > 0 && ! isset($countedPaidSets[$sid])) {
                    $countedPaidSets[$sid] = true;
                    $totalPaidGlobal += $paidInSet;
                }

                $played = (float) ($set?->played_amount ?? 0);
                $partTax = $taxService->calculateForParticipation((float) $result->premio_por_participacion, $played, $ticketPrice);
                $lineTaxTotal = round($partTax['tax_withheld'] * $partTotal, 2);
                $lineGrossTotal = round((float) $result->premio_total, 2);
                $lineNetTotal = round($lineGrossTotal - $lineTaxTotal, 2);
                $entityTax += $lineTaxTotal;
                $entityNet += $lineNetTotal;

                $lines[] = [
                    'number' => $result->winning_number,
                    'set_name' => $set->set_name ?? ('Set #'.($result->set_id ?? '—')),
                    'type' => $isDigital ? 'digital' : ($isPhysical ? 'fisico' : null),
                    'type_label' => $isDigital ? 'Digital' : ($isPhysical ? 'Físico' : null),
                    'decimos' => $decimos,
                    'decimos_label' => EntityLotteryPrizeService::formatDecimosLabel($decimos),
                    'premio_por_decimo' => (float) $result->premio_por_decimo,
                    'participaciones' => $partTotal,
                    'pagadas' => $paidInSet,
                    'pendientes_pago' => max(0, $partTotal - $paidInSet),
                    'premio_total' => $lineGrossTotal,
                    'retencion_hacienda' => $lineTaxTotal,
                    'premio_neto' => $lineNetTotal,
                    'premio_por_participacion' => (float) $result->premio_por_participacion,
                    'retencion_por_participacion' => $partTax['tax_withheld'],
                    'neto_por_participacion' => $partTax['net'],
                ];
                $totalLines++;
            }

            $totalTax += $entityTax;
            $totalNet += $entityNet;

            $entities[] = [
                'id' => (int) $entity->id,
                'name' => $entity->name,
                'stats' => $stats,
                'premio_total' => round($entityPrize, 2),
                'retencion_total' => round($entityTax, 2),
                'premio_neto_total' => round($entityNet, 2),
                'special_prize' => $specialPrizeHintsByEntity[(int) $entity->id] ?? null,
                'lines' => $lines,
            ];
        }

        return [
            'entities' => $entities,
            'totals' => [
                'premio_total' => round($totalPrize, 2),
                'retencion_total' => round($totalTax, 2),
                'premio_neto_total' => round($totalNet, 2),
                'pagadas_total' => $totalPaidGlobal,
                'lineas' => $totalLines,
                'entidades' => count($entities),
            ],
        ];
    }

    /**
     * Participaciones vendidas de una entidad (físicas y digitales).
     * Incluye vendidas definitivas y digitales pendientes de vinculación (reserva_venta_digital).
     */
    private function getSoldParticipationsForEntity(Entity $entity, Lottery $lottery)
    {
        return Participation::query()
            ->with(['set.reserve'])
            ->soldForScrutiny()
            ->whereHas('set.reserve', function ($query) use ($lottery) {
                $query->where('lottery_id', $lottery->id);
            })
            ->where(function ($query) use ($entity) {
                $query->where('entity_id', $entity->id)
                    ->orWhereHas('set', function ($setQuery) use ($entity) {
                        $setQuery->where('entity_id', $entity->id);
                    });
            })
            ->get();
    }

    /**
     * Números de la reserva que juega una participación.
     * En reservas multi-número, cada participación juega TODOS los números.
     *
     * @return array<int, string>
     */
    private function getParticipationReservedNumbers(Participation $participation): array
    {
        $reservedNumbers = $participation->set?->reserve?->reservation_numbers ?? [];
        if (empty($reservedNumbers) || ! is_array($reservedNumbers)) {
            return [];
        }

        $nums = [];
        foreach ($reservedNumbers as $number) {
            $s = trim((string) $number);
            if ($s !== '') {
                $nums[] = $s;
            }
        }

        return array_values(array_unique($nums));
    }

    /**
     * @deprecated Usar getParticipationReservedNumbers(); se mantiene por compatibilidad de llamadas puntuales.
     */
    private function getParticipationReservedNumber(Participation $participation): ?string
    {
        $nums = $this->getParticipationReservedNumbers($participation);

        return $nums[0] ?? null;
    }

    /**
     * Comprueba si la participación pertenece a un número premiado (escrutinio por categoría).
     */
    private function participationMatchesWinningNumbers(Participation $participation, array $categoryWinningNumbers): bool
    {
        foreach ($this->getParticipationReservedNumbers($participation) as $number) {
            foreach ($categoryWinningNumbers as $winningNumber) {
                if ($this->compareNumbers($number, $winningNumber)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Sincroniza totales de entidad con el escrutinio por categoría (premio real por set vendido).
     */
    private function enrichScrutinyDataWithCategoryResults(array $scrutinyData, array $scrutinyResultsByEntity): array
    {
        foreach ($scrutinyData['entities'] as &$data) {
            $entityId = $data['entity']->id;
            if (! isset($scrutinyResultsByEntity[$entityId])) {
                continue;
            }

            $result = $data['result'];
            $entityCategoryResults = $scrutinyResultsByEntity[$entityId];
            $winningParticipations = $this->countUniqueWinningParticipationsForEntity($entityCategoryResults);
            $winningNumbers = [];

            foreach ($entityCategoryResults as $categoryResult) {
                if (! empty($categoryResult['number'])) {
                    $winningNumbers[] = (string) $categoryResult['number'];
                }
            }

            if ($winningParticipations > 0) {
                $result->winning_participations = $winningParticipations;
                $result->winning_numbers = array_values(array_unique($winningNumbers));
                $result->total_winning = count($result->winning_numbers);
            }
        }
        unset($data);

        return $scrutinyData;
    }

    /**
     * Preparar datos para el escrutinio
     */
    private function prepareScrutinyData($lottery, $entitiesWithReserves, array $scrutinyResults = [])
    {
        $scrutinyData = [];
        $lotteryResult = $lottery->result;
        $categoryWinningNumbers = collect($scrutinyResults)
            ->pluck('number')
            ->filter(fn ($n) => $n !== null && $n !== '')
            ->values()
            ->all();
        
        // Variables para calcular totales globales
        $allWinningNumbers = [];
        $allNonWinningNumbers = [];
        $totalPrizeAmount = 0;
        
        // Obtener TODOS los números únicos de TODAS las reservas de la administración
        $allReservedNumbers = [];
        foreach ($entitiesWithReserves as $entity) {
            $reserves = Reserve::where('entity_id', $entity->id)
                ->where('lottery_id', $lottery->id)
                ->where('status', 1)
                ->get();
                
            foreach ($reserves as $reserve) {
                if ($reserve->reservation_numbers) {
                    $allReservedNumbers = array_merge($allReservedNumbers, $reserve->reservation_numbers);
                }
            }
        }
        $allReservedNumbers = array_unique($allReservedNumbers);

        foreach ($entitiesWithReserves as $entity) {
            $allAssignedParticipations = $this->getSoldParticipationsForEntity($entity, $lottery);

            // Contar participaciones emitidas y devueltas directamente en SQL (evita agotar RAM con ->get())
            $allParticipationsCount = Participation::where(function ($query) use ($entity) {
                    $query->where('entity_id', $entity->id)
                        ->orWhereHas('set', function ($setQuery) use ($entity) {
                            $setQuery->where('entity_id', $entity->id);
                        });
                })
                ->whereHas('set.reserve', function ($query) use ($lottery) {
                    $query->where('lottery_id', $lottery->id);
                })
                ->whereIn('status', ['vendida', 'pagada', 'disponible', 'asignada', 'devuelta'])
                ->count();

            $returnedParticipationsCount = Participation::where(function ($query) use ($entity) {
                    $query->where('entity_id', $entity->id)
                        ->orWhereHas('set', function ($setQuery) use ($entity) {
                            $setQuery->where('entity_id', $entity->id);
                        });
                })
                ->whereHas('set.reserve', function ($query) use ($lottery) {
                    $query->where('lottery_id', $lottery->id);
                })
                ->where('status', 'devuelta')
                ->count();

            // Números reservados con participaciones vendidas (todos los de cada reserva)
            $assignedNumbers = [];
            foreach ($allAssignedParticipations as $participation) {
                foreach ($this->getParticipationReservedNumbers($participation) as $number) {
                    $assignedNumbers[] = $number;
                }
            }
            $assignedNumbers = array_values(array_unique($assignedNumbers));

            // Fallback legacy: solo si no hay escrutinio por categoría
            $legacyWinningNumbers = [];
            if (empty($categoryWinningNumbers)) {
                $tempEntityResult = new ScrutinyEntityResult([
                    'entity_id' => $entity->id,
                    'reserved_numbers' => $assignedNumbers,
                    'total_reserved' => $allAssignedParticipations->count(),
                    'total_issued' => $allParticipationsCount,
                    'total_sold' => $allAssignedParticipations->count(),
                    'total_returned' => $returnedParticipationsCount,
                ]);
                $tempEntityResult->calculatePrizes($lotteryResult, $lottery->lotteryType);
                $legacyWinningNumbers = $tempEntityResult->winning_numbers ?? [];
            }

            $relevantWinningNumbers = ! empty($categoryWinningNumbers)
                ? $categoryWinningNumbers
                : $legacyWinningNumbers;

            $winningParticipations = [];
            $winningParticipationsByNumber = [];
            $totalWinningParticipations = 0;

            foreach ($allAssignedParticipations as $participation) {
                if (! $this->participationMatchesWinningNumbers($participation, $relevantWinningNumbers)) {
                    continue;
                }

                $winningParticipations[] = $participation;
                $totalWinningParticipations++;

                // Cada participación cuenta en TODOS los números premiados de su reserva
                foreach ($this->getParticipationReservedNumbers($participation) as $number) {
                    foreach ($relevantWinningNumbers as $winningNumber) {
                        if ($this->compareNumbers($number, $winningNumber)) {
                            $key = (string) $winningNumber;
                            $winningParticipationsByNumber[$key] = ($winningParticipationsByNumber[$key] ?? 0) + 1;
                            break;
                        }
                    }
                }
            }

            $winningNumbers = [];
            foreach ($winningParticipations as $participation) {
                foreach ($this->getParticipationReservedNumbers($participation) as $number) {
                    $winningNumbers[] = $number;
                }
            }
            $winningNumbers = array_values(array_unique($winningNumbers));

            // Calcular participaciones sin premio (sets sin números ganadores)
            $nonWinningParticipations = $allAssignedParticipations->count() - count($winningParticipations);

            // Crear el resultado final con solo las participaciones de sets ganadores
            $entityResult = new ScrutinyEntityResult([
                'entity_id' => $entity->id,
                'reserved_numbers' => $assignedNumbers, // Usar todos los números de participaciones vendidas
                'total_reserved' => count($winningParticipations), // Solo participaciones de sets ganadores
                'total_issued' => $allParticipationsCount, // Total de participaciones emitidas
                'total_sold' => count($winningParticipations), // Solo participaciones de sets ganadores
                //'total_sold' => $allAssignedParticipations->count(), // Solo participaciones de sets ganadores
                'total_returned' => $returnedParticipationsCount,
                'total_non_winning' => $nonWinningParticipations // Participaciones sin premio
            ]);

            $entityResult->winning_participations = $totalWinningParticipations;
            
            // Calcular los premios con las participaciones ganadoras por número
            $entityResult->calculatePrizes($lotteryResult, $lottery->lotteryType, $winningParticipationsByNumber);

            if ($totalWinningParticipations > 0) {
                $entityResult->winning_numbers = $winningNumbers;
                $entityResult->total_winning = count($winningNumbers);
                $entityResult->winning_participations = $totalWinningParticipations;
            }

            // Acumular números ganadores para el total global
            $allWinningNumbers = array_merge($allWinningNumbers, $entityResult->winning_numbers);
            
            // Solo acumular el premio si la entidad tiene números ganadores
            if ($entityResult->total_winning > 0) {
                $totalPrizeAmount += $entityResult->total_prize_amount;
            }

            $scrutinyData[] = [
                'entity' => $entity,
                'result' => $entityResult
            ];
        }

        // Calcular totales de participaciones (no números únicos)
        $totalWinningParticipations = 0;
        $totalNonWinningParticipations = 0;
        
        foreach ($scrutinyData as $data) {
            $result = $data['result'];
            $totalWinningParticipations += $result->total_winning;
            $totalNonWinningParticipations += ($result->total_issued ?? 0) - ($result->total_winning ?? 0);
        }

        return [
            'entities' => $scrutinyData,
            'summary' => [
                'unique_winning_numbers' => $totalWinningParticipations,
                'unique_non_winning_numbers' => $totalNonWinningParticipations,
                'total_prize_amount' => $totalPrizeAmount
            ]
        ];
    }

    /**
     * Procesar resultados de todas las entidades
     */
    private function processEntityResults($scrutiny, $lottery)
    {
        $lotteryResult = $lottery->result;
        
        // Obtener entidades con reservas para este sorteo
        $entitiesWithReserves = Entity::forUser(auth()->user())
            ->where('administration_id', $scrutiny->administration_id)
            ->whereHas('reserves', function ($query) use ($lottery) {
                $query->where('lottery_id', $lottery->id)
                      ->where('status', 1);
            })
            ->with(['reserves' => function ($query) use ($lottery) {
                $query->where('lottery_id', $lottery->id)
                      ->where('status', 1);
            }])
            ->get();

        foreach ($entitiesWithReserves as $entity) {
            // Obtener participaciones asignadas de esta entidad para este sorteo
            $allAssignedParticipations = Participation::where('entity_id', $entity->id)
                ->whereHas('set.reserve', function ($query) use ($lottery) {
                    $query->where('lottery_id', $lottery->id);
                })
                ->soldForScrutiny()
                ->get();

            // Contar participaciones disponibles/asignadas en SQL (evita agotar RAM con ->get())
            $allParticipationsCount = Participation::where('entity_id', $entity->id)
                ->whereHas('set.reserve', function ($query) use ($lottery) {
                    $query->where('lottery_id', $lottery->id);
                })
                ->whereIn('status', ['disponible', 'asignada'])
                ->count();

            // Números de todas las reservas con participaciones vendidas
            $assignedNumbers = [];
            foreach ($allAssignedParticipations as $participation) {
                foreach ($this->getParticipationReservedNumbers($participation) as $number) {
                    $assignedNumbers[] = $number;
                }
            }
            $assignedNumbers = array_values(array_unique($assignedNumbers));

            // Calcular premios para obtener los números ganadores
            $tempEntityResult = new ScrutinyEntityResult([
                'entity_id' => $entity->id,
                'reserved_numbers' => $assignedNumbers,
                'total_reserved' => $allAssignedParticipations->count(),
                'total_issued' => $allParticipationsCount,
                'total_sold' => $allAssignedParticipations->count(),
                'total_returned' => 0
            ]);

            $tempEntityResult->calculatePrizes($lotteryResult, $lottery->lotteryType);
            $relevantWinningNumbers = $tempEntityResult->winning_numbers ?? [];

            // Filtrar participaciones: sets cuya reserva tiene algún número ganador
            $winningParticipations = [];
            $winningParticipationsByNumber = [];
            $totalWinningParticipations = 0;

            foreach ($allAssignedParticipations as $participation) {
                if (! $this->participationMatchesWinningNumbers($participation, $relevantWinningNumbers)) {
                    continue;
                }

                $winningParticipations[] = $participation;
                $totalWinningParticipations++;

                foreach ($this->getParticipationReservedNumbers($participation) as $number) {
                    foreach ($relevantWinningNumbers as $winningNumber) {
                        if ($this->compareNumbers($number, $winningNumber)) {
                            $key = (string) $winningNumber;
                            $winningParticipationsByNumber[$key] = ($winningParticipationsByNumber[$key] ?? 0) + 1;
                            break;
                        }
                    }
                }
            }

            $winningNumbers = [];
            foreach ($winningParticipations as $participation) {
                foreach ($this->getParticipationReservedNumbers($participation) as $number) {
                    $winningNumbers[] = $number;
                }
            }
            $winningNumbers = array_values(array_unique($winningNumbers));

            // Calcular participaciones sin premio (sets sin números ganadores)
            $nonWinningParticipations = $allAssignedParticipations->count() - count($winningParticipations);

            // Crear o actualizar resultado de la entidad con solo las participaciones de sets ganadores
            $entityResult = ScrutinyEntityResult::updateOrCreate([
                'administration_lottery_scrutiny_id' => $scrutiny->id,
                'entity_id' => $entity->id
            ], [
                'reserved_numbers' => $winningNumbers,
                'total_reserved' => count($winningParticipations), // Solo participaciones de sets ganadores
                'total_issued' => $allParticipationsCount, // Total de participaciones emitidas
                'total_sold' => count($winningParticipations), // Solo participaciones de sets ganadores
                'total_returned' => 0,
                'total_non_winning' => $nonWinningParticipations // Participaciones sin premio
            ]);

            $entityResult->winning_participations = $totalWinningParticipations;
            
            // Calcular los premios con las participaciones ganadoras por número
            $entityResult->calculatePrizes($lotteryResult, $lottery->lotteryType, $winningParticipationsByNumber);
            $entityResult->save();
        }
    }


    /**
     * Obtener números reservados para una administración y sorteo
     */
    private function getReservedNumbersForAdministration($administrationId, $lotteryId)
    {
        $reservedNumbers = [];
        
        $entities = Entity::forUser(auth()->user())
            ->where('administration_id', $administrationId)
            ->whereHas('reserves', function ($query) use ($lotteryId) {
                $query->where('lottery_id', $lotteryId)
                      ->where('status', 1);
            })
            ->with(['reserves' => function ($query) use ($lotteryId) {
                $query->where('lottery_id', $lotteryId)
                      ->where('status', 1);
            }])
            ->get();

        foreach ($entities as $entity) {
            foreach ($entity->reserves as $reserve) {
                if ($reserve->reservation_numbers) {
                    $reservedNumbers = array_merge($reservedNumbers, $reserve->reservation_numbers);
                }
            }
        }

        return array_unique($reservedNumbers);
    }

    /**
     * Calcular escrutinio por categoría para números individuales (premios al décimo)
     */
    private function calculateCategoryScrutiny($lottery, $reservedNumbers)
    {
        $calculator = app(LotteryPrizeCalculator::class);
        $lotteryResult = $lottery->result;
        $typeIdentifier = $lottery->getLotteryTypeIdentifier();

        $results = [];
        foreach ($reservedNumbers as $number) {
            $calculation = $calculator->calculate($number, $lotteryResult, $typeIdentifier);

            if ($calculation['total_prize'] > 0) {
                $results[] = [
                    'number' => $number,
                    'number_str' => $calculation['number'],
                    'total_prize' => $calculation['total_prize'] / 10,
                    'categories' => array_map(fn ($prize) => [
                        'categoria' => $prize['name'],
                        'premio_decimo' => $prize['amount'] / 10,
                        'key' => $prize['key'],
                    ], $calculation['prizes']),
                ];
            }
        }

        usort($results, function ($a, $b) {
            return $b['total_prize'] <=> $a['total_prize'];
        });

        return $results;
    }

    /**
     * Comparar números normalizando formatos (con/sin ceros a la izquierda)
     */
    private function compareNumbers($number1, $number2)
    {
        return str_pad($number1, 5, '0', STR_PAD_LEFT) === str_pad($number2, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Organizar resultados del escrutinio por categoría agrupados por entidad
     */
    private function organizeResultsByEntity($scrutinyResults, $entitiesWithReserves, $lotteryId)
    {
        $resultsByEntity = [];
        
        // Crear un mapa de números por entidad
        $numbersByEntity = [];
        foreach ($entitiesWithReserves as $entity) {
            $entityNumbers = [];
            foreach ($entity->reserves as $reserve) {
                if ($reserve->reservation_numbers) {
                    $entityNumbers = array_merge($entityNumbers, $reserve->reservation_numbers);
                }
            }
            $numbersByEntity[$entity->id] = array_unique($entityNumbers);
        }
        
        // Agrupar resultados por entidad y calcular décimos por set individual
        foreach ($entitiesWithReserves as $entity) {
            $entityResults = [];
            $entityNumbers = $numbersByEntity[$entity->id] ?? [];
            $totalEntityPrize = 0;

            foreach ($scrutinyResults as $scrutinyResult) {
                if (! $this->numberBelongsToEntityReserve($scrutinyResult['number'], $entityNumbers)) {
                    continue;
                }

                $decimosInfo = $this->calculateDecimosForNumberBySets($scrutinyResult['number'], $entity, $lotteryId);

                $premioPorDecimo = $scrutinyResult['total_prize'];
                $premioTotalNumero = 0;
                foreach ($decimosInfo['sets_info'] ?? [] as $setInfo) {
                    $importeJugado = $setInfo['importe_jugado'] ?? 0;
                    $ticketPrice = $decimosInfo['ticket_price'] ?? 0;
                    $participacionesVendidas = (int) ($setInfo['participations_vendidas'] ?? 0);
                    if ($ticketPrice > 0 && $importeJugado > 0 && $participacionesVendidas > 0) {
                        $premioPorParticipacion = $premioPorDecimo * ($importeJugado / $ticketPrice);
                        $premioTotalNumero += $premioPorParticipacion * $participacionesVendidas;
                    }
                }
                $totalEntityPrize += $premioTotalNumero;

                // Copia explícita: no reutilizar el array de $scrutinyResults por referencia
                $entityResults[] = array_merge($scrutinyResult, [
                    'decimos_info' => $decimosInfo,
                    'premio_total_numero' => $premioTotalNumero,
                    'premio_total_entidad' => $totalEntityPrize,
                ]);
            }

            if (! empty($entityResults)) {
                foreach ($entityResults as $index => $entityResult) {
                    $entityResults[$index]['premio_total_entidad'] = $totalEntityPrize;
                }
                $resultsByEntity[$entity->id] = $entityResults;
            }
        }

        return $resultsByEntity;
    }

    /**
     * Comprueba si un número premiado pertenece a la reserva de la entidad.
     */
    private function numberBelongsToEntityReserve($number, array $entityNumbers): bool
    {
        foreach ($entityNumbers as $entityNumber) {
            if ($this->compareNumbers((string) $number, (string) $entityNumber)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Índice de un número en una lista de reserva (comparación normalizada).
     */
    private function findNumberIndexInList($number, array $numbers): int|false
    {
        foreach ($numbers as $index => $candidate) {
            if ($this->compareNumbers((string) $number, (string) $candidate)) {
                return (int) $index;
            }
        }

        return false;
    }

    /**
     * Calcular décimos para un número específico por sets individuales
     */
    private function calculateDecimosForNumberBySets($number, $entity, $lotteryId)
    {
        $lottery = Lottery::find($lotteryId);
        $ticketPrice = $lottery->ticket_price ?? 0; // Precio del décimo del sorteo
        
        $totalParticipations = 0;
        $totalDecimos = 0;
        $setsInfo = [];
        
        \Log::info("=== CALCULANDO DÉCIMOS PARA NÚMERO: {$number} ===");
        \Log::info("Entidad: {$entity->name} (ID: {$entity->id})");
        \Log::info("Precio del décimo del sorteo: {$ticketPrice}");
        \Log::info("Total reservas de la entidad: " . count($entity->reserves));
        
        // Recorrer cada reserva de la entidad
        foreach ($entity->reserves as $reserve) {
            \Log::info("--- Procesando reserva ID: {$reserve->id} ---");
            \Log::info("Números en reserva: " . json_encode($reserve->reservation_numbers));
            
            if ($reserve->reservation_numbers) {
                $numberIndex = $this->findNumberIndexInList($number, $reserve->reservation_numbers);
                \Log::info("Índice del número {$number} en reserva: " . ($numberIndex !== false ? $numberIndex : 'NO ENCONTRADO'));
                
                if ($numberIndex !== false) {
                    // Obtener todos los sets de esta reserva
                    $sets = Set::where('reserve_id', $reserve->id)->get();
                    \Log::info("Sets encontrados en reserva: " . count($sets));
                    
                    foreach ($sets as $set) {
                        \Log::info("--- Procesando Set ID: {$set->id} ---");
                        \Log::info("Precio del set: {$set->price_per_participation}");
                        \Log::info("Donativo del set: {$set->donation_amount}");
                        
                        // Todas las participaciones vendidas del set juegan TODOS los números de la reserva
                        $participations = Participation::where('set_id', $set->id)
                            ->soldForScrutiny()
                            ->where(function ($query) use ($entity) {
                                $query->where('entity_id', $entity->id)
                                    ->orWhereHas('set', function ($setQuery) use ($entity) {
                                        $setQuery->where('entity_id', $entity->id);
                                    });
                            });

                        $participacionesVendidas = (clone $participations)->count();
                        \Log::info("Participaciones vendidas para número {$number} en set {$set->id}: {$participacionesVendidas}");
                        
                        if ($participacionesVendidas > 0) {
                            $totalParticipations += $participacionesVendidas;
                            
                            // Obtener el precio real de la participación (played_amount del set)
                            $pricePerParticipation = $set->played_amount ?? 0;
                            \Log::info("Precio real del set: {$pricePerParticipation}");
                            $donationAmount = $set->donation_amount ?? 0;
                            $importeJugado = $pricePerParticipation; // No restar el donativo
                            
                            \Log::info("Set {$set->id}: {$participacionesVendidas} participaciones vendidas, Precio Real: {$pricePerParticipation}, Donativo: {$donationAmount}, Importe Jugado: {$importeJugado}");
                            
                            if ($importeJugado > 0 && $ticketPrice > 0) {
                                $participacionesPorDecimo = $ticketPrice / $importeJugado;
                                $decimosDeEsteSet = ceil(($participacionesVendidas / $participacionesPorDecimo) * 100) / 100;
                                $totalDecimos += $decimosDeEsteSet;
                                
                                $isPhysical = ((int) ($set->physical_participations ?? 0) > 0)
                                    && ((int) ($set->digital_participations ?? 0) <= 0);
                                $isDigital = ((int) ($set->digital_participations ?? 0) > 0)
                                    && ((int) ($set->physical_participations ?? 0) <= 0);

                                $setsInfo[] = [
                                    'set_id' => $set->id,
                                    'set_name' => $set->set_name ?? ('Set #'.$set->id),
                                    'set_type' => $isDigital ? 'digital' : ($isPhysical ? 'fisico' : 'mixto'),
                                    'set_type_label' => $isDigital ? 'Digital' : ($isPhysical ? 'Físico' : 'Mixto'),
                                    'participations_vendidas' => $participacionesVendidas,
                                    'importe_jugado' => $importeJugado,
                                    'participaciones_por_decimo' => $participacionesPorDecimo,
                                    'decimos' => $decimosDeEsteSet
                                ];
                                
                                \Log::info("Set {$set->id}: {$participacionesVendidas} participaciones, {$participacionesPorDecimo} por décimo, {$decimosDeEsteSet} décimos");
                            } else {
                                \Log::info("Set {$set->id}: No se puede calcular - Importe jugado: {$importeJugado}, Precio décimo: {$ticketPrice}");
                            }
                        } else {
                            \Log::info("Set {$set->id}: No hay participaciones vendidas para este número");
                        }
                    }
                } else {
                    \Log::info("Número {$number} no encontrado en esta reserva");
                }
            } else {
                \Log::info("Reserva sin números");
            }
        }
        
        \Log::info("Total décimos calculados: {$totalDecimos} para número {$number}");
        
        return [
            'total_participations' => $totalParticipations,
            'total_decimos' => $totalDecimos,
            'ticket_price' => $ticketPrice,
            'sets_info' => $setsInfo
        ];
    }

    /**
     * Guardar escrutinio definitivamente
     */
    public function save(Request $request, $lotteryId)
    {
        $administrationId = session('selected_administration.id');

        if (!$administrationId) {
            return redirect()->route('lottery.administrations')
                ->with('error', 'Debe seleccionar una administración primero');
        }

        $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
            ->where('lottery_id', $lotteryId)
            ->first();

        if (!$scrutiny) {
            return redirect()->route('lottery.results')
                ->with('error', 'No se encontró el escrutinio');
        }

        if (!$scrutiny->is_scrutinized) {
            return redirect()->route('lottery.scrutiny', $lotteryId)
                ->with('error', 'Debe completar el escrutinio antes de guardarlo');
        }

        if ($scrutiny->is_saved) {
            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                ->with('info', 'El escrutinio ya ha sido guardado');
        }

        $prizePaymentService = app(EntityLotteryPrizePaymentService::class);
        $blockedMessage = $prizePaymentService->administrationScrutinyBlockedMessage((int) $administrationId, (int) $lotteryId);
        if ($blockedMessage !== null) {
            return redirect()->route('lottery.scrutiny', $lotteryId)
                ->with('error', $blockedMessage);
        }

        $pendingChanges = is_array(($scrutiny->scrutiny_summary ?? [])['admin_result_changes'] ?? null)
            ? $scrutiny->scrutiny_summary['admin_result_changes']
            : [];

        $reason = trim((string) $request->input('reason', ''));
        if ($pendingChanges !== [] && mb_strlen($reason) < 3) {
            return redirect()->back()
                ->with('error', 'Debes indicar el motivo de las modificaciones realizadas antes de aceptar el escrutinio.');
        }

        try {
            $alreadySaved = false;
            $auditLog = null;

            DB::transaction(function () use ($administrationId, $lotteryId, $pendingChanges, $reason, $request, &$alreadySaved, &$auditLog) {
                $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
                    ->where('lottery_id', $lotteryId)
                    ->lockForUpdate()
                    ->first();

                if (! $scrutiny) {
                    throw new \RuntimeException('No se encontró el escrutinio');
                }
                if (! $scrutiny->is_scrutinized) {
                    throw new \RuntimeException('Debe completar el escrutinio antes de guardarlo');
                }
                if ($scrutiny->is_saved) {
                    $alreadySaved = true;

                    return;
                }

                if ($pendingChanges !== []) {
                    $summary = is_array($scrutiny->scrutiny_summary) ? $scrutiny->scrutiny_summary : [];
                    $summary['admin_result_change_reason'] = $reason;
                    $scrutiny->scrutiny_summary = $summary;

                    $firstChange = $pendingChanges[0];
                    $firstDetail = $scrutiny->detailedResults()->first();
                    $auditLog = ScrutinyResultAuditLog::create([
                        'scrutiny_id' => $scrutiny->id,
                        'detailed_result_id' => $firstDetail?->id,
                        'lottery_id' => (int) $lotteryId,
                        'administration_id' => (int) $administrationId,
                        'entity_id' => $firstDetail?->entity_id,
                        'set_id' => $firstDetail?->set_id,
                        'user_id' => Auth::id(),
                        'action' => 'admin_result_override',
                        'old_winning_number' => mb_substr((string) ($firstChange['old'] ?? '—'), 0, 10),
                        'new_winning_number' => mb_substr((string) ($firstChange['new'] ?? '—'), 0, 10),
                        'old_premio_por_decimo' => 0,
                        'new_premio_por_decimo' => 0,
                        'old_premio_por_participacion' => 0,
                        'new_premio_por_participacion' => 0,
                        'old_premio_total' => 0,
                        'new_premio_total' => (float) ($summary['total_prize_amount'] ?? 0),
                        'confirmation_word' => 'aceptar cambios',
                        'reason' => $reason,
                        'ip_address' => $request->ip(),
                    ]);
                }

                $scrutiny->update([
                    'is_saved' => true,
                    'saved_at' => now(),
                    'saved_by' => Auth::id(),
                    'scrutiny_summary' => $scrutiny->scrutiny_summary,
                ]);

                app(EntityLotteryPrizePaymentService::class)->syncAfterScrutinySaved($scrutiny);
            });

            if ($alreadySaved) {
                return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                    ->with('info', 'El escrutinio ya ha sido guardado');
            }

            if ($auditLog !== null && $pendingChanges !== []) {
                $auditLog->load(['lottery', 'administration', 'entity', 'user']);
                try {
                    $superAdminEmails = User::query()
                        ->where('role', User::ROLE_SUPER_ADMIN)
                        ->whereNotNull('email')
                        ->pluck('email')
                        ->filter()
                        ->unique()
                        ->values();

                    $panelUrl = route('lottery.show-results', $lotteryId);
                    foreach ($superAdminEmails as $email) {
                        Mail::to($email)->send(new ScrutinyResultModifiedAlertMail($auditLog, $panelUrl, $pendingChanges));
                    }
                } catch (\Throwable $e) {
                    Log::warning('No se pudo enviar alerta de modificación de escrutinio al SuperAdmin', [
                        'audit_log_id' => $auditLog->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                ->with('success', 'Escrutinio guardado exitosamente');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Error al guardar el escrutinio: ' . $e->getMessage());
        }
    }

    /**
     * Permite a la Administración corregir un número o importe en su borrador de escrutinio
     * antes de confirmarlo (is_saved = false), registrando auditoría y avisando al SuperAdmin.
     */
    public function adjustDetailedResult(Request $request, $lotteryId, $detailedResultId)
    {
        $administrationId = session('selected_administration.id');
        if (!$administrationId) {
            return redirect()->route('lottery.administrations')
                ->with('error', 'Debe seleccionar una administración primero');
        }

        $administration = Administration::forUser(auth()->user())->findOrFail($administrationId);

        $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $administration->id)
            ->where('lottery_id', $lotteryId)
            ->firstOrFail();

        if (!$scrutiny->is_scrutinized) {
            return redirect()->route('lottery.scrutiny', $lotteryId)
                ->with('error', 'El escrutinio aún no ha sido generado');
        }

        if ($scrutiny->is_saved) {
            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administration->id])
                ->with('error', 'El escrutinio ya está confirmado y no puede modificarse');
        }

        $request->merge([
            'confirmation_word' => mb_strtolower(trim((string) $request->input('confirmation_word', ''))),
            'reason' => trim((string) $request->input('reason', '')),
        ]);

        $validated = $request->validate([
            'winning_number' => ['required', 'string', 'regex:/^\d{1,5}$/'],
            'premio_por_decimo' => ['required', 'numeric', 'min:0'],
            'confirmation_word' => ['required', 'string', 'in:cambiar resultado'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'winning_number.regex' => 'El número premiado debe tener entre 1 y 5 dígitos.',
            'confirmation_word.in' => 'Debes escribir exactamente "cambiar resultado" para aplicar el cambio.',
            'reason.required' => 'Debes indicar un motivo para modificar el resultado.',
            'reason.min' => 'El motivo debe tener al menos 3 caracteres.',
        ]);

        $detailedResult = ScrutinyDetailedResult::with('set')
            ->where('id', $detailedResultId)
            ->where('scrutiny_id', $scrutiny->id)
            ->firstOrFail();

        $lottery = Lottery::findOrFail($lotteryId);

        $newWinningNumber = PrizeTaxService::padNumber($validated['winning_number']);
        $newPremioPorDecimo = round((float) $validated['premio_por_decimo'], 2);

        $ticketPrice = (float) ($lottery->ticket_price ?? 0);
        $playedAmount = (float) ($detailedResult->set?->played_amount ?? 0);
        $totalParticipations = (int) $detailedResult->total_participations;

        if ($ticketPrice > 0 && $playedAmount > 0) {
            $newPremioPorParticipacion = round($newPremioPorDecimo * ($playedAmount / $ticketPrice), 2);
        } elseif ((float) $detailedResult->premio_por_decimo > 0) {
            $ratio = (float) $detailedResult->premio_por_participacion / (float) $detailedResult->premio_por_decimo;
            $newPremioPorParticipacion = round($newPremioPorDecimo * $ratio, 2);
        } else {
            $newPremioPorParticipacion = round($newPremioPorDecimo, 2);
        }

        $newPremioTotal = round($newPremioPorParticipacion * $totalParticipations, 2);

        $auditLog = DB::transaction(function () use (
            $scrutiny,
            $detailedResult,
            $lottery,
            $administration,
            $newWinningNumber,
            $newPremioPorDecimo,
            $newPremioPorParticipacion,
            $newPremioTotal,
            $validated,
            $request
        ) {
            $log = ScrutinyResultAuditLog::create([
                'scrutiny_id' => $scrutiny->id,
                'detailed_result_id' => $detailedResult->id,
                'lottery_id' => $lottery->id,
                'administration_id' => $administration->id,
                'entity_id' => $detailedResult->entity_id,
                'set_id' => $detailedResult->set_id,
                'user_id' => Auth::id(),
                'action' => 'update_detailed_result',
                'old_winning_number' => $detailedResult->winning_number,
                'new_winning_number' => $newWinningNumber,
                'old_premio_por_decimo' => $detailedResult->premio_por_decimo,
                'new_premio_por_decimo' => $newPremioPorDecimo,
                'old_premio_por_participacion' => $detailedResult->premio_por_participacion,
                'new_premio_por_participacion' => $newPremioPorParticipacion,
                'old_premio_total' => $detailedResult->premio_total,
                'new_premio_total' => $newPremioTotal,
                'confirmation_word' => $validated['confirmation_word'],
                'reason' => $validated['reason'] ?? null,
                'ip_address' => $request->ip(),
            ]);

            $categories = is_array($detailedResult->winning_categories) ? $detailedResult->winning_categories : [];
            $categories[] = [
                'categoria' => 'Corrección manual Administración',
                'premio_decimo' => $newPremioPorDecimo,
                'key' => 'manual_admin_override',
                'updated_at' => now()->toIso8601String(),
                'user_id' => Auth::id(),
            ];

            $detailedResult->update([
                'winning_number' => $newWinningNumber,
                'premio_por_decimo' => $newPremioPorDecimo,
                'premio_por_participacion' => $newPremioPorParticipacion,
                'premio_total' => $newPremioTotal,
                'winning_categories' => $categories,
            ]);

            $summary = is_array($scrutiny->scrutiny_summary) ? $scrutiny->scrutiny_summary : [];
            $summary['total_prize_amount'] = (float) ScrutinyDetailedResult::where('scrutiny_id', $scrutiny->id)->sum('premio_total');
            $scrutiny->update(['scrutiny_summary' => $summary]);

            return $log;
        });

        $auditLog->load(['lottery', 'administration', 'entity', 'user']);

        // Notificar por correo a todos los SuperAdmin
        try {
            $superAdminEmails = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->values();

            $panelUrl = route('lottery.show-results', $lottery->id);
            foreach ($superAdminEmails as $email) {
                Mail::to($email)->send(new ScrutinyResultModifiedAlertMail($auditLog, $panelUrl));
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar alerta de modificación de escrutinio al SuperAdmin', [
                'audit_log_id' => $auditLog->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->route('lottery.show-administration-scrutiny', [$lotteryId, $administration->id])
            ->with('success', 'Resultado corregido bajo responsabilidad de la administración. Se ha registrado en auditoría y avisado al SuperAdmin.');
    }

    /**
     * Guardar resultados detallados del escrutinio
     */
    private function saveDetailedScrutinyResults($scrutiny, $scrutinyResultsByEntity, $lottery)
    {
        $specialPrizeHintsByEntity = $this->specialPrizeHintsByEntity((int) $lottery->id, (int) $scrutiny->administration_id);

        foreach ($scrutinyResultsByEntity as $entityId => $entityResults) {
            $specialHint = $specialPrizeHintsByEntity[(int) $entityId] ?? null;

            foreach ($entityResults as $categoryResult) {
                $decimosInfo = $categoryResult['decimos_info'] ?? [];
                $premioPorDecimo = (float) $categoryResult['total_prize'];
                $normalizedWinningNumber = PrizeTaxService::padNumber((string) $categoryResult['number']);

                // Si no hay participaciones vendidas en ningún set, no insertar filas fantasma en scrutiny_detailed_results
                if (empty($decimosInfo['sets_info'])) {
                    continue;
                }

                // Premio especial a fracción/serie (un único décimo ganador): repartir proporcionalmente al importe jugado en los sets de ese número
                $specialExtraTotal = 0.0;
                $totalPlayedEurosInNumber = 0.0;
                $categories = $categoryResult['categories'] ?? [];
                if (
                    is_array($specialHint)
                    && ! empty($specialHint['numero'])
                    && ! empty($specialHint['importe'])
                    && PrizeTaxService::padNumber((string) $specialHint['numero']) === $normalizedWinningNumber
                ) {
                    $specialExtraTotal = max(0.0, (float) $specialHint['importe']);
                    foreach ($decimosInfo['sets_info'] as $si) {
                        $totalPlayedEurosInNumber += ((float) ($si['importe_jugado'] ?? 0)) * ((int) ($si['participations_vendidas'] ?? 0));
                    }
                    if ($specialExtraTotal > 0.0 && $totalPlayedEurosInNumber > 0.0) {
                        $categories[] = [
                            'categoria' => sprintf(
                                'Premio Especial (serie %s, fracción %s)',
                                $specialHint['serie'] ?? '—',
                                $specialHint['fraccion'] ?? '—'
                            ),
                            'premio_decimo' => $specialExtraTotal,
                            'key' => 'premioFraccionSeriePrimerPremio',
                        ];
                    }
                }

                foreach ($decimosInfo['sets_info'] as $setInfo) {
                    $premioPorParticipacion = 0.0;
                    $importeJugado = (float) ($setInfo['importe_jugado'] ?? 0);
                    $ticketPrice = (float) ($decimosInfo['ticket_price'] ?? 0);
                    $participacionesVendidas = (int) ($setInfo['participations_vendidas'] ?? 0);

                    if ($participacionesVendidas <= 0) {
                        continue;
                    }

                    if ($ticketPrice > 0 && $importeJugado > 0) {
                        $porcentajeParticipacion = $importeJugado / $ticketPrice;
                        $premioPorParticipacion = $premioPorDecimo * $porcentajeParticipacion;
                    }

                    if ($specialExtraTotal > 0.0 && $totalPlayedEurosInNumber > 0.0 && $importeJugado > 0.0) {
                        $premioPorParticipacion += $specialExtraTotal * ($importeJugado / $totalPlayedEurosInNumber);
                    }

                    $premioPorParticipacion = round($premioPorParticipacion, 2);
                    $premioTotalSet = round($premioPorParticipacion * $participacionesVendidas, 2);

                    DB::table('scrutiny_detailed_results')->insert([
                        'scrutiny_id' => $scrutiny->id,
                        'entity_id' => $entityId,
                        'winning_number' => $normalizedWinningNumber,
                        'set_id' => $setInfo['set_id'],
                        'premio_por_decimo' => $premioPorDecimo,
                        'premio_por_participacion' => $premioPorParticipacion,
                        'total_decimos' => ceil((float) ($setInfo['decimos'] ?? 0) * 100) / 100,
                        'total_participations' => $participacionesVendidas,
                        'premio_total' => $premioTotalSet,
                        'winning_categories' => json_encode($categories),
                        'created_at' => now(),
                        'updated_at' => now()
                    ]);
                }
            }
        }
    }

    /**
     * Eliminar escrutinio (solo si no está finalizado)
     */
    public function delete($lotteryId, $administrationId)
    {
        $user = Auth::user();
        $selectedAdminId = (int) session('selected_administration.id', 0);
        if (! $user || (! $user->isSuperAdmin() && $selectedAdminId !== (int) $administrationId)) {
            return redirect()->route('lottery.results')
                ->with('error', 'Sin permisos para eliminar este escrutinio');
        }

        $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $administrationId)
            ->where('lottery_id', $lotteryId)
            ->first();

        if (!$scrutiny) {
            return redirect()->route('lottery.results')
                ->with('error', 'No se encontró el escrutinio');
        }

        if ($scrutiny->is_saved || $scrutiny->is_scrutinized) {
            return redirect()->route('lottery.show-administration-scrutiny', [$lotteryId, $administrationId])
                ->with('error', 'No se puede eliminar un escrutinio ya finalizado');
        }

        $scrutiny->delete();

        return redirect()->route('lottery.results')
            ->with('success', 'Escrutinio eliminado exitosamente');
    }
}
