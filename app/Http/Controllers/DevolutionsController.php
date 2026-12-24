<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Participation;
use App\Models\Entity;
use App\Models\Seller;
use App\Models\Lottery;
use App\Models\Reserve;
use App\Models\Set;
use App\Models\Devolution;
use App\Models\DevolutionDetail;
use App\Models\DevolutionPayment;
use App\Models\ParticipationActivityLog;
use App\Models\EntityLotteryPrizeSetting;
use App\Mail\DevolutionReturnedToAdministrationMail;
use App\Mail\DevolutionReturnedToEntityManagerMail;
use App\Jobs\GenerateDevolutionPdfJob;
use App\Jobs\ProcessDevolutionDeleteTask;
use App\Jobs\ProcessDevolutionTask;
use App\Models\BackgroundTask;
use App\Services\CommunicationEmailService;
use App\Services\BackgroundTaskService;
use App\Services\EntityLotteryPrizePaymentService;
use App\Services\LegalAcceptanceService;
use App\Services\SellerLiquidationService;
use App\Services\SellerSettlementRegistrationService;
use App\Services\LotteryDeadlineClosureService;
use App\Models\SellerSettlement;
use App\Models\SellerSettlementPayment;
use App\Models\LotteryDeadlineAdminDecision;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DevolutionsController extends Controller
{
    use \App\Support\VerifiesActionIdentity;
    private function currentUser(): ?User
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user;
    }
    /**
     * Precio unitario vendedor→entidad: PVP (jugado + donación).
     */
    private static function pricePerParticipationSet(Set $set): float
    {
        return $set->pricePerParticipation();
    }

    /**
     * Precio unitario entidad→administración según LOTTERY_DONATION_RECIPIENT.
     */
    private static function administrationLiquidationUnitPrice(Set $set): float
    {
        return $set->administrationLiquidationUnitPrice();
    }

    /**
     * Redondea al alza un importe jugado al múltiplo del valor del décimo del sorteo
     * (solo aplica a Entidad → Administración; los vendedores no llevan redondeo).
     */
    private static function roundUpToDecimo(float $amount, ?Lottery $lottery): float
    {
        if ($amount <= 0.009) {
            return 0.0;
        }
        $ticketPrice = (float) ($lottery?->ticket_price ?? 0);
        if ($ticketPrice <= 0) {
            $ticketPrice = 20.0;
        }

        return round(ceil(($amount - 0.0001) / $ticketPrice) * $ticketPrice, 2);
    }

    /**
     * Liquidación y décimos redondeados por cada número de la reserva.
     * Un décimo no se reparte entre números distintos.
     *
     * @param  array<int, array{set: Set, count: int}>  $setsWithCounts
     * @return array{
     *     total_liquidation: float,
     *     full_decimos_count: int,
     *     played_exact: float,
     *     numbers_breakdown: list<array{number: string, played_exact: float, decimos: int, ticket_price: float, total: float, rounding_diff: float}>
     * }
     */
    private static function calculatePerNumberLiquidation(array $setsWithCounts, ?Lottery $lottery): array
    {
        $ticketPrice = (float) ($lottery?->ticket_price ?? 0);
        if ($ticketPrice <= 0) {
            $ticketPrice = 20.0;
        }

        $byNumber = [];
        $playedExactTotal = 0.0;

        foreach ($setsWithCounts as $item) {
            $set = $item['set'] ?? null;
            $count = max(0, (int) ($item['count'] ?? 0));
            if (! $set || $count <= 0) {
                continue;
            }

            $set->loadMissing('reserve:id,reservation_numbers');
            $unitPrice = self::administrationLiquidationUnitPrice($set);
            $amountSet = $count * $unitPrice;
            $playedExactTotal += $amountSet;

            $rawNums = is_array($set->reserve?->reservation_numbers) ? $set->reserve->reservation_numbers : [];
            $nums = array_values(array_filter(array_map(fn ($n) => trim((string) $n), $rawNums), fn ($n) => $n !== ''));
            if ($nums === []) {
                $nums = ['_unico_'];
            }

            $perNumberAmount = $amountSet / count($nums);
            foreach ($nums as $num) {
                $byNumber[$num] = ($byNumber[$num] ?? 0.0) + $perNumberAmount;
            }
        }

        $totalLiquidation = 0.0;
        $fullDecimosCount = 0;
        $breakdown = [];

        foreach ($byNumber as $num => $amountNum) {
            $amountNum = round($amountNum, 4);
            if ($amountNum <= 0.009) {
                continue;
            }
            $decimos = (int) ceil(($amountNum - 0.0001) / $ticketPrice);
            $totalNum = round($decimos * $ticketPrice, 2);
            $totalLiquidation += $totalNum;
            $fullDecimosCount += $decimos;

            if ($num !== '_unico_') {
                $breakdown[] = [
                    'number' => (string) $num,
                    'played_exact' => round($amountNum, 2),
                    'decimos' => $decimos,
                    'ticket_price' => round($ticketPrice, 2),
                    'total' => $totalNum,
                    'rounding_diff' => max(0.0, round($totalNum - $amountNum, 2)),
                ];
            }
        }

        return [
            'total_liquidation' => round($totalLiquidation, 2),
            'full_decimos_count' => $fullDecimosCount,
            'played_exact' => round($playedExactTotal, 2),
            'numbers_breakdown' => $breakdown,
        ];
    }

    /**
     * Campos de desglose económico y redondeo a décimos para el resumen de liquidación.
     *
     * @param  list<array{number: string, played_exact: float, decimos: int, ticket_price: float, total: float, rounding_diff: float}>  $numbersBreakdown
     * @return array<string, float|int|list<array<string, float|int|string>>>
     */
    private static function buildEconomicBreakdownFields(
        float $playedExact,
        float $donationAmount,
        float $totalLiquidation,
        float $registeredPayments,
        ?Lottery $lottery,
        ?string $tipoDevolucion,
        ?int $fullDecimosOverride = null,
        array $numbersBreakdown = []
    ): array {
        $isAdminFlow = $tipoDevolucion !== 'vendedor';
        $ticketPrice = (float) ($lottery?->ticket_price ?? 0);
        if ($ticketPrice <= 0) {
            $ticketPrice = 20.0;
        }
        $fullDecimosCount = $isAdminFlow
            ? ($fullDecimosOverride !== null
                ? $fullDecimosOverride
                : ($playedExact > 0.009 ? (int) ceil(($playedExact - 0.0001) / $ticketPrice) : 0))
            : 0;
        $decimoRoundingDiff = $isAdminFlow
            ? max(0.0, round($totalLiquidation - $playedExact, 2))
            : 0.0;
        $saldoExact = round($totalLiquidation - $registeredPayments, 2);
        $surplusAmount = ($isAdminFlow && $saldoExact < -0.009) ? round(abs($saldoExact), 2) : 0.0;

        return [
            'played_exact' => round($playedExact, 2),
            'donation_amount' => round($donationAmount, 2),
            'total_pvp' => round($playedExact + $donationAmount, 2),
            'ticket_price' => round($ticketPrice, 2),
            'full_decimos_count' => $fullDecimosCount,
            'decimo_rounding_diff' => $decimoRoundingDiff,
            'surplus_amount' => $surplusAmount,
            'numbers_breakdown' => $isAdminFlow ? $numbersBreakdown : [],
        ];
    }

    /**
     * Pagos netos previos registrados para Entidad → Administración en un sorteo/pool de reservas.
     */
    private function entityAdministrationNetPaid(int $entityId, int $lotteryId, array $reserveIds = []): float
    {
        if ($entityId <= 0 || $lotteryId <= 0) {
            return 0.0;
        }

        $q = Devolution::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->whereNull('seller_id')
            ->with('payments');

        if (! empty($reserveIds)) {
            $q->where(function ($sub) use ($reserveIds) {
                $sub->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
            });
        }

        $paid = 0.0;
        foreach ($q->get() as $dev) {
            $paid += (float) $dev->payments->sum('amount');
        }

        return round($paid, 2);
    }

    /**
     * Precio de liquidación según tipo de devolución.
     */
    private static function liquidationUnitPrice(Set $set, ?string $tipoDevolucion): float
    {
        return $tipoDevolucion === 'vendedor'
            ? self::pricePerParticipationSet($set)
            : self::administrationLiquidationUnitPrice($set);
    }

    /**
     * Dinero de liquidación de vendedor: siempre a nivel SORTEO (misma base que la deuda del listado).
     * No mezclar importe de una sola reserva con pagos acumulados del sorteo entero.
     *
     * @param  array<int>  $returnParticipationIds  IDs que se van a devolver en esta operación
     * @return array{total_liquidation: float, registered_payments: float, total_to_pay: float}|array{registered_payments: float, total_to_pay: float}
     */
    private function sellerLiquidationPaymentFields(
        ?string $tipoDevolucion,
        $sellerId,
        $lotteryId,
        float $totalLiquidation,
        array $returnParticipationIds = [],
        bool $overwriteLiquidation = false,
        ?array $reserveIds = null
    ): array {
        if ($tipoDevolucion !== 'vendedor' || ! $sellerId || ! $lotteryId) {
            return [
                'registered_payments' => 0.0,
                'total_to_pay' => max(0, round($totalLiquidation, 2)),
            ];
        }

        $settlementService = app(SellerSettlementRegistrationService::class);
        $returnIds = array_values(array_unique(array_map('intval', $returnParticipationIds)));
        $remainingValue = round((float) $settlementService
            ->eligibleParticipations((int) $sellerId, (int) $lotteryId, $reserveIds)
            ->reject(fn ($p) => in_array((int) $p->id, $returnIds, true))
            ->sum(fn ($p) => SellerSettlementRegistrationService::participationPrice($p)), 2);
        $registeredPayments = round($settlementService->previousPaid((int) $sellerId, (int) $lotteryId, $reserveIds), 2);

        $fields = [
            'registered_payments' => $registeredPayments,
            'total_to_pay' => max(0, round($remainingValue - $registeredPayments, 2)),
            'refund_to_seller' => max(0, round($registeredPayments - $remainingValue, 2)),
        ];

        if ($overwriteLiquidation) {
            $fields['total_liquidation'] = $remainingValue;
        }

        return $fields;
    }

    /**
     * Resumen entidad→administración (paso liquidar): las digitales disponibles/asignadas del pool
     * se auto-devuelven al liquidar, por tanto cuentan como "devueltas" en esa UI.
     * En devolución parcial (Aceptar) no se tocan. "Disponibles" = físicas aún no devueltas a mano.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Participation>  $baseQuery
     * @param  iterable<\App\Models\Participation>  $manualReturnParticipations
     * @return array{returned_participations: int, available_participations: int, returned_digitales_auto: int, returned_fisicas_manual: int}
     */
    private function buildAdministrationSummaryParticipationCounts(
        $baseQuery,
        iterable $manualReturnParticipations = [],
        int $alreadyReturnedInDb = 0
    ): array {
        $manual = collect($manualReturnParticipations);
        $manualIds = $manual->pluck('id')->filter()->values()->all();
        $returnedFisicasManual = $manual->filter(
            fn ($p) => $p->participation_code === null || ! str_starts_with((string) $p->participation_code, '1D/')
        )->count();

        $digitalesAutoQuery = (clone $baseQuery)
            ->whereIn('status', ['disponible', 'asignada'])
            ->whereRaw("participation_code LIKE '1D/%'");
        if ($manualIds !== []) {
            $digitalesAutoQuery->whereNotIn('id', $manualIds);
        }
        $digitalesAutoDevolver = $digitalesAutoQuery->count();

        $disponiblesFisicasQuery = (clone $baseQuery)
            ->whereIn('status', ['disponible', 'asignada'])
            ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')");
        if ($manualIds !== []) {
            $disponiblesFisicasQuery->whereNotIn('id', $manualIds);
        }
        $disponiblesFisicasRestantes = (clone $disponiblesFisicasQuery)->count();
        $availableParticipationsList = (clone $disponiblesFisicasQuery)
            ->with('set:id,set_name,set_number')
            ->orderBy('participation_number')
            ->limit(250)
            ->get()
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'code' => $p->display_participation_code ?: (string) $p->participation_number,
                'set_name' => $p->set?->set_name ?: ('Set '.($p->set?->set_number ?? '')),
                'status_text' => $p->status_text,
                'status_badge' => $p->status_badge,
            ])
            ->values()
            ->all();

        return [
            'returned_participations' => $alreadyReturnedInDb + $returnedFisicasManual + $digitalesAutoDevolver,
            'available_participations' => $disponiblesFisicasRestantes,
            'available_participations_list' => $availableParticipationsList,
            'returned_digitales_auto' => $digitalesAutoDevolver,
            'returned_fisicas_manual' => $returnedFisicasManual,
        ];
    }

    /**
     * Premio especial (serie/fracción) solo aplica a liquidación entidad→administración.
     */
    private function specialPrizeRequirementForTipo(?string $tipoDevolucion, ?int $lotteryId): array
    {
        if ($tipoDevolucion === 'vendedor' || $tipoDevolucion === 'anulacion') {
            return ['required' => false];
        }

        return $this->buildSpecialPrizeRequirement($lotteryId);
    }

    /**
     * Unidades de premio especial a cubrir en entidad→admin: solo participaciones VENDIDAS
     * (físicas + digitales). No incluye stock disponible/asignado al vendedor.
     *
     * @param  array<int, int>  $setIds
     * @return array{count: int, amount: float}
     */
    private function computeAdministrationSpecialPrizeUnits(array $setIds): array
    {
        $setIds = array_values(array_filter(array_map('intval', $setIds)));
        if ($setIds === []) {
            return ['count' => 0, 'amount' => 0.0];
        }

        $count = 0;
        $amount = 0.0;

        foreach ($setIds as $setId) {
            $set = Set::forUser(auth()->user())->find($setId);
            if (! $set) {
                continue;
            }
            $price = self::pricePerParticipationSet($set);

            $fisicasVendidas = Participation::forUser(auth()->user())
                ->where('set_id', $setId)
                ->sold()
                ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                ->count();

            $digitalesVendidas = Participation::forUser(auth()->user())
                ->where('set_id', $setId)
                ->sold()
                ->whereRaw("participation_code LIKE '1D/%'")
                ->count();

            $n = $fisicasVendidas + $digitalesVendidas;
            $count += $n;
            $amount += $n * $price;
        }

        return ['count' => $count, 'amount' => round($amount, 2)];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<int, int>  $setIds
     * @return array<string, mixed>
     */
    private function appendSpecialPrizeSummaryFields(
        array $summary,
        ?string $tipoDevolucion,
        ?int $lotteryId,
        array $setIds = []
    ): array {
        $summary['special_prize_requirement'] = $this->specialPrizeRequirementForTipo($tipoDevolucion, $lotteryId);

        if ($tipoDevolucion === 'vendedor' || $tipoDevolucion === 'anulacion') {
            $summary['special_prize_required_fractions'] = 0;
            $summary['special_prize_amount'] = 0.0;

            return $summary;
        }

        $units = $this->computeAdministrationSpecialPrizeUnits($setIds);
        $summary['special_prize_required_fractions'] = $units['count'];
        $summary['special_prize_amount'] = $units['amount'];

        $entityIdForPrize = (int) (request()->input('entity_id') ?? 0);
        if ($entityIdForPrize <= 0 && ! empty($setIds)) {
            $entityIdForPrize = (int) (Set::query()->whereIn('id', $setIds)->value('entity_id') ?? 0);
        }

        $lotteryForPrize = $lotteryId ? Lottery::query()->find($lotteryId, ['id', 'draw_date']) : null;
        $drawDate = $lotteryForPrize?->draw_date ? Carbon::parse($lotteryForPrize->draw_date)->startOfDay() : null;
        $isDrawDayOrAfter = $drawDate !== null && now()->startOfDay()->gte($drawDate);

        $prizeSetting = ($entityIdForPrize > 0 && $lotteryId)
            ? EntityLotteryPrizeSetting::query()
                ->where('entity_id', $entityIdForPrize)
                ->where('lottery_id', $lotteryId)
                ->first()
            : null;

        $summary['prize_payment_mode'] = $prizeSetting?->prize_payment_mode;
        $summary['prize_mode_locked'] = $prizeSetting !== null && $prizeSetting->mode_locked_at !== null;
        $summary['is_draw_day_or_after'] = $isDrawDayOrAfter;
        $summary['can_edit_prize_mode'] = app(EntityLotteryPrizePaymentService::class)
            ->canChangePrizePaymentMode($this->currentUser(), $lotteryForPrize);
        $summary['draw_date_formatted'] = $drawDate ? $drawDate->format('d/m/Y') : null;

        return $summary;
    }

    /**
     * Determina si el sorteo requiere captura obligatoria de serie/fracción
     * por tener premio especial con serie y fracción.
     */
    private function buildSpecialPrizeRequirement(?int $lotteryId): array
    {
        if (! $lotteryId) {
            return ['required' => false];
        }

        $lottery = Lottery::query()
            ->with(['result', 'lotteryType'])
            ->find($lotteryId);

        if (! $lottery) {
            return ['required' => false];
        }

        $premioEspecial = $lottery->result?->premio_especial;
        $primerPremio = $lottery->result?->primer_premio;

        $specialSerie = null;
        $specialFraccion = null;
        $specialNumero = null;
        $specialImporte = null;

        // Priorizar premio_especial cuando tenga serie/fracción
        if (is_array($premioEspecial) && !empty($premioEspecial['serie']) && !empty($premioEspecial['fraccion'])) {
            $specialSerie = $premioEspecial['serie'];
            $specialFraccion = $premioEspecial['fraccion'];
            $specialNumero = $premioEspecial['numero'] ?? $premioEspecial['decimo'] ?? null;
            $rawPrize = $premioEspecial['premio'] ?? $premioEspecial['prize'] ?? null;
            if ($rawPrize !== null && is_numeric($rawPrize)) {
                $rawPrize = (float) $rawPrize;
                // LAE suele enviar céntimos (p. ej. 1500000000 = 15.000.000 €).
                $specialImporte = $rawPrize >= 100000 ? round($rawPrize / 100, 2) : round($rawPrize, 2);
            }
        }

        // Fallback: muchos sorteos guardan serie/fracción en primer_premio
        if (($specialSerie === null || $specialFraccion === null) && is_array($primerPremio) && !empty($primerPremio['serie']) && !empty($primerPremio['fraccion'])) {
            $specialSerie = $primerPremio['serie'];
            $specialFraccion = $primerPremio['fraccion'];
            $specialNumero = $specialNumero ?? ($primerPremio['numero'] ?? $primerPremio['decimo'] ?? null);
        }

        $hasSerie = !empty($specialSerie);
        $hasFraccion = !empty($specialFraccion);
        $seriesConfigured = (int) ($lottery->lotteryType?->series ?? 0);

        $required = $hasSerie && $hasFraccion && $seriesConfigured > 0;

        return [
            'required' => $required,
            'max_series' => $seriesConfigured,
            'premio_especial_numero' => $specialNumero,
            'premio_especial_serie' => $specialSerie,
            'premio_especial_fraccion' => $specialFraccion,
            'premio_especial_importe' => $specialImporte,
        ];
    }

    /**
     * Valida y normaliza la distribución de serie/fracción enviada en liquidación.
     */
    private function validateSpecialPrizeSettlementData(
        $rawSpecialPrizeData,
        array $requirement,
        int $requiredFractions,
        float $totalLiquidation
    ): array {
        $isStrictRequired = (bool) ($requirement['required'] ?? false);

        if (!$isStrictRequired && (!is_array($rawSpecialPrizeData) || empty($rawSpecialPrizeData['assignments']))) {
            return ['valid' => true, 'normalized' => null];
        }

        if (!is_array($rawSpecialPrizeData) || empty($rawSpecialPrizeData['assignments']) || !is_array($rawSpecialPrizeData['assignments'])) {
            return ['valid' => false, 'message' => 'Debes completar la asignación de series/fracciones para el premio especial.'];
        }

        $maxSeries = (int) ($requirement['max_series'] ?? 0);
        $normalizedAssignments = [];
        $used = [];
        $totalAssignedFractions = 0;

        foreach ($rawSpecialPrizeData['assignments'] as $assignment) {
            $serie = (int) ($assignment['serie'] ?? 0);
            $fracciones = $assignment['fracciones'] ?? [];

            if ($serie < 1 || $serie > $maxSeries) {
                return ['valid' => false, 'message' => "La serie {$serie} está fuera de rango. Solo se permiten series entre 1 y {$maxSeries}."];
            }
            if (!is_array($fracciones) || empty($fracciones)) {
                return ['valid' => false, 'message' => "La serie {$serie} no tiene fracciones válidas asignadas."];
            }

            $normalizedFractions = [];
            foreach ($fracciones as $fraction) {
                $fractionInt = (int) $fraction;
                if ($fractionInt < 1 || $fractionInt > 10) {
                    return ['valid' => false, 'message' => "La fracción {$fractionInt} de la serie {$serie} es inválida. Debe estar entre 1 y 10."];
                }

                $key = $serie . '-' . $fractionInt;
                if (isset($used[$key])) {
                    return ['valid' => false, 'message' => "La serie {$serie}, fracción {$fractionInt}, está duplicada en la liquidación."];
                }
                $used[$key] = true;
                $normalizedFractions[] = $fractionInt;
            }

            sort($normalizedFractions);
            $normalizedFractions = array_values(array_unique($normalizedFractions));
            $totalAssignedFractions += count($normalizedFractions);

            $normalizedAssignments[] = [
                'serie' => $serie,
                'fracciones' => $normalizedFractions,
            ];
        }

        usort($normalizedAssignments, fn ($a, $b) => $a['serie'] <=> $b['serie']);

        if ($isStrictRequired) {
            if ($requiredFractions <= 0) {
                return ['valid' => false, 'message' => 'No hay participaciones para liquidar en el premio especial.'];
            }

            if ($totalAssignedFractions !== $requiredFractions) {
                return [
                    'valid' => false,
                    'message' => "La asignación de series/fracciones debe cubrir exactamente {$requiredFractions} décimos. Actualmente llevas {$totalAssignedFractions}.",
                ];
            }
        }

        $winningSerie = isset($requirement['premio_especial_serie']) ? (int) $requirement['premio_especial_serie'] : 0;
        $winningFraccion = isset($requirement['premio_especial_fraccion']) ? (int) $requirement['premio_especial_fraccion'] : 0;
        $entityHoldsWinningFraction = false;
        if ($winningSerie > 0 && $winningFraccion > 0) {
            foreach ($normalizedAssignments as $assignment) {
                if ((int) ($assignment['serie'] ?? 0) !== $winningSerie) {
                    continue;
                }
                $fracs = array_map('intval', $assignment['fracciones'] ?? []);
                if (in_array($winningFraccion, $fracs, true)) {
                    $entityHoldsWinningFraction = true;
                    break;
                }
            }
        }

        return [
            'valid' => true,
            'normalized' => [
                'required_fractions' => $requiredFractions,
                'assigned_fractions' => $totalAssignedFractions,
                'max_series' => $maxSeries,
                'premio_especial_numero' => $requirement['premio_especial_numero'] ?? null,
                'premio_especial_serie' => $requirement['premio_especial_serie'] ?? null,
                'premio_especial_fraccion' => $requirement['premio_especial_fraccion'] ?? null,
                'premio_especial_importe' => $requirement['premio_especial_importe'] ?? null,
                'entity_holds_winning_fraction' => $entityHoldsWinningFraction,
                'total_liquidation' => round($totalLiquidation, 2),
                'assignments' => $normalizedAssignments,
            ],
        ];
    }

    /**
     * Mutaciones de devoluciones/anulaciones: superadmin, administración (sus entidades) y gestor responsable aceptado.
     * La cuenta de panel de la entidad no (solo consulta en web); el mensaje lo indica si aplica.
     */
    private function devolutionEntityPermissionErrorIfAny(int $entityId): ?\Illuminate\Http\JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        if ($user->canManageEntityDevolutions($entityId)) {
            return null;
        }

        $isEntityPanel = $user->isPanelAccount()
            && $user->panel_account_type === 'entity'
            && (int) $user->panel_account_id === $entityId;

        return response()->json([
            'success' => false,
            'message' => $isEntityPanel
                ? 'Las devoluciones y anulaciones las tramita el gestor responsable. Use el usuario personal del responsable (tras aceptar la invitación) o un usuario de su administración.'
                : 'Solo el gestor responsable de la entidad (invitación aceptada) puede tramitar devoluciones y anulaciones.',
        ], 403);
    }

    /**
     * En liquidaciones entidad→admin el gestor de entidad no puede registrar/editar pagos.
     */
    private function forbidEntityManagerAdminLiquidationPayments(Devolution $devolution): ?\Illuminate\Http\JsonResponse
    {
        if ($devolution->seller_id) {
            return null;
        }

        $user = $this->currentUser();
        if ($user && $user->canLiquidateEntityToAdministration((int) $devolution->entity_id)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Los pagos de liquidación a administración solo los gestiona la administración (o superadmin).',
        ], 403);
    }

    private function redirectUnlessDevolutionsWebAccess(): ?\Illuminate\Http\RedirectResponse
    {
        $user = $this->currentUser();
        if (! $user || ! $user->hasAccessToDevolutionsModule()) {
            return redirect()->route('dashboard')->with(
                'error',
                'No tiene acceso al módulo de devoluciones.'
            );
        }

        return null;
    }

    private function jsonUnlessDevolutionsWebAccess(): ?\Illuminate\Http\JsonResponse
    {
        $user = $this->currentUser();
        if (! $user || ! $user->hasAccessToDevolutionsModule()) {
            return response()->json([
                'success' => false,
                'message' => 'No tiene acceso al módulo de devoluciones.',
            ], 403);
        }

        return null;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Devolution>  $query
     */
    private function scopeDevolutionsToManagedEntities($query): void
    {
        $user = $this->currentUser();
        if (! $user) {
            $query->whereRaw('1 = 0');

            return;
        }

        $ids = $user->devolutionManagedEntityIds();
        if ($ids === null) {
            return;
        }
        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->whereIn('entity_id', $ids);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $entityFilterIdRaw = $request->query('entity_id');
        $entityFilterId = $entityFilterIdRaw !== null && $entityFilterIdRaw !== ''
            ? (int) $entityFilterIdRaw
            : null;

        // La vista consolidada se construye con $consolidatedRows; ya no se cargan todas las devoluciones
        // con sus participaciones (consumía casi toda la memoria en entidades grandes y no se mostraban).
        if ($entityFilterId !== null && ! $this->currentUser()->canManageEntityDevolutions($entityFilterId)) {
            abort(403, 'No tienes permisos para gestionar devoluciones de esta entidad.');
        }

        $devolutions = collect();
        $latestCumulativePdfByReserve = [];

        $user = $this->currentUser();
        $isSuperOrAdmin = $user->isSuperAdmin() || $user->isAdministration();
        $canLiquidateToAdministration = $isSuperOrAdmin;
        $canFinalizeEntityToAdministration = $user->canAccessEntityToAdministrationDevolutions(
            $entityFilterId ? (int) $entityFilterId : null
        ) && ! $canLiquidateToAdministration;
        $canAccessAdministracionAmbito = $canLiquidateToAdministration || $canFinalizeEntityToAdministration;
        $tipoParam = $request->query('tipo');
        $selectedTipo = in_array($tipoParam, ['vendedor', 'administracion'], true) ? $tipoParam : null;
        $selectedReserveId = (int) $request->query('reserve_id', 0) ?: null;

        $entityReserves = [];
        if (! $isSuperOrAdmin) {
            $entityReserves = $this->buildEntityReserveOptionsForUser($user, $entityFilterId);
            if (! $selectedReserveId && count($entityReserves) === 1) {
                $selectedReserveId = (int) $entityReserves[0]['reserve_id'];
            }
        }

        // Gestores sin permiso de cierre: solo ámbito vendedor. Con canFinalize pueden abrir administración (sin cobro).
        if (! $canAccessAdministracionAmbito) {
            if ($tipoParam === 'administracion') {
                return redirect()->route('devolutions.index', array_filter([
                    'tipo' => 'vendedor',
                    'reserve_id' => $selectedReserveId,
                    'entity_id' => $entityFilterId,
                ]))->with(
                    'error',
                    'No tienes permiso para el ámbito de devolución a administración.'
                );
            }
            if ($selectedTipo === null) {
                $selectedTipo = 'vendedor';
            }
        }

        // La entidad ya está dentro: elegida la reserva, no se vuelve a preguntar vendedor o administración.
        // El cambio de ámbito queda en las pastillas del listado.
        if (! $isSuperOrAdmin && $selectedReserveId && $selectedTipo === null) {
            $selectedTipo = $canAccessAdministracionAmbito ? 'administracion' : 'vendedor';
        }

        if (! $isSuperOrAdmin && ! $selectedReserveId && count($entityReserves) > 1) {
            $viewMode = 'choose_reserve';
        } elseif (! $selectedTipo) {
            $viewMode = 'choose_type';
        } else {
            $viewMode = 'table';
        }

        $createDevolutionParams = [];
        if ($selectedTipo) {
            $createDevolutionParams['tipo'] = $selectedTipo;
        }
        if ($selectedReserveId) {
            $createDevolutionParams['reserve_id'] = $selectedReserveId;
            foreach ($entityReserves as $opt) {
                if ((int) $opt['reserve_id'] === (int) $selectedReserveId) {
                    $createDevolutionParams['entity_id'] = $opt['entity_id'];
                    $createDevolutionParams['lottery_id'] = $opt['lottery_id'];
                    break;
                }
            }
        }

        $fullySoldPendingClosures = $this->findFullySoldPendingClosuresForUser($user);
        $isEntitySellerDirectMode = ! $isSuperOrAdmin && $selectedTipo === 'vendedor';
        $consolidatedRows = [];
        if ($viewMode === 'table') {
            if ($isEntitySellerDirectMode) {
                $consolidatedRows = $this->buildDirectEntitySellerRows($user, $entityFilterId, $selectedReserveId);
            } else {
                $consolidatedRows = $selectedTipo === 'vendedor'
                    ? $this->buildConsolidatedSellerDevolutionRows($user, $entityFilterId, $selectedReserveId)
                    : $this->buildConsolidatedDevolutionRows($user, $entityFilterId, $selectedReserveId);
            }
        }
        $canManageEconomicEntries = $isSuperOrAdmin;

        return view('devolutions.index', compact(
            'devolutions',
            'latestCumulativePdfByReserve',
            'fullySoldPendingClosures',
            'consolidatedRows',
            'canManageEconomicEntries',
            'isSuperOrAdmin',
            'canLiquidateToAdministration',
            'canFinalizeEntityToAdministration',
            'canAccessAdministracionAmbito',
            'isEntitySellerDirectMode',
            'viewMode',
            'selectedTipo',
            'selectedReserveId',
            'entityReserves',
            'createDevolutionParams'
        ));
    }

    /**
     * Filas directas por vendedor para usuarios de Entidad en "Devolución Vendedor".
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildDirectEntitySellerRows(User $user, ?int $entityFilterId = null, ?int $reserveFilterId = null): array
    {
        $reservesQuery = Reserve::forUser($user)
            ->where('status', 1)
            ->with(['entity:id,name,province,city', 'lottery:id,name,draw_date,deadline_date,ticket_price'])
            ->orderBy('id');

        $managedIds = $user->devolutionManagedEntityIds();
        if ($managedIds !== null) {
            if ($managedIds === []) {
                return [];
            }
            $reservesQuery->whereIn('entity_id', $managedIds);
        }
        if ($entityFilterId !== null) {
            $reservesQuery->where('entity_id', $entityFilterId);
        }
        if ($reserveFilterId !== null) {
            $reservesQuery->where('id', $reserveFilterId);
        }

        $reserves = $reservesQuery->get(['id', 'entity_id', 'lottery_id', 'reservation_numbers']);
        if ($reserves->isEmpty()) {
            return [];
        }

        $groups = [];
        foreach ($reserves as $reserve) {
            if (! $reserve->entity || ! $reserve->lottery) {
                continue;
            }
            $nums = is_array($reserve->reservation_numbers) ? $reserve->reservation_numbers : [];
            $numKey = Set::normalizeReservationNumbersKey($nums);
            if ($numKey === '') {
                $numKey = 'id:'.$reserve->id;
            }
            $fullKey = $reserve->entity_id.':'.$reserve->lottery_id.':'.$numKey;
            if (! isset($groups[$fullKey])) {
                $groups[$fullKey] = [
                    'anchor_id' => (int) $reserve->id,
                    'reserve_ids' => [],
                    'entity' => $reserve->entity,
                    'lottery' => $reserve->lottery,
                    'numbers' => $nums,
                ];
            }
            $groups[$fullKey]['reserve_ids'][] = (int) $reserve->id;
        }

        $liquidationService = app(SellerLiquidationService::class);
        $canReadOnly = $user->isEntityPanelReadOnly();
        $rows = [];

        foreach ($groups as $group) {
            $entity = $group['entity'];
            $lottery = $group['lottery'];
            $reserveIds = array_values(array_unique($group['reserve_ids']));
            sort($reserveIds);
            $anchorId = $reserveIds[0];

            $sets = Set::query()
                ->whereIn('reserve_id', $reserveIds)
                ->get(['id', 'played_amount']);
            if ($sets->isEmpty()) {
                continue;
            }

            $setIds = $sets->pluck('id')->all();
            $importeNum = (float) ($sets->first()->played_amount ?? 0);
            $nums = array_values(array_filter($group['numbers'], fn ($n) => trim((string) $n) !== ''));
            $numeroLabel = ! empty($nums) ? implode(' · ', $nums) : '—';

            $sellers = Seller::query()
                ->whereHas('entities', fn ($q) => $q->where('entities.id', $entity->id))
                ->with('user:id,name,last_name,last_name2')
                ->get();

            if ($sellers->isEmpty()) {
                continue;
            }

            $sellerIds = $sellers->pluck('id')->map(fn ($id) => (int) $id)->all();
            $pendingBySeller = $liquidationService->getPendingLiquidationBySellerLottery($sellerIds, (int) $lottery->id, $reserveIds);

            $partStats = [];
            $statsRows = Participation::query()
                ->whereIn('set_id', $setIds)
                ->whereIn('seller_id', $sellerIds)
                ->selectRaw("seller_id, COUNT(*) as total, SUM(CASE WHEN status IN ('vendida', 'pagada') THEN 1 ELSE 0 END) as vendidas, SUM(CASE WHEN status IN ('disponible', 'asignada') THEN 1 ELSE 0 END) as disponibles, SUM(CASE WHEN status = 'anulada' THEN 1 ELSE 0 END) as anuladas")
                ->groupBy('seller_id')
                ->get();
            foreach ($statsRows as $sr) {
                $partStats[(int) $sr->seller_id] = [
                    'asignadas' => (int) $sr->total,
                    'vendidas' => (int) $sr->vendidas,
                    'disponibles' => (int) $sr->disponibles,
                    'anuladas' => (int) $sr->anuladas,
                ];
            }

            $returnedBySeller = DevolutionDetail::query()
                ->selectRaw('devolutions.seller_id, COUNT(devolution_details.id) as total')
                ->join('devolutions', 'devolutions.id', '=', 'devolution_details.devolution_id')
                ->where('devolutions.entity_id', $entity->id)
                ->where('devolutions.lottery_id', $lottery->id)
                ->whereIn('devolutions.seller_id', $sellerIds)
                ->whereIn('devolution_details.action', ['devolver', 'devolver_vendedor'])
                ->where(function ($sub) use ($reserveIds) {
                    $sub->whereIn('devolutions.reserve_id', $reserveIds)->orWhereNull('devolutions.reserve_id');
                })
                ->groupBy('devolutions.seller_id')
                ->pluck('total', 'devolutions.seller_id');

            $latestDevBySeller = Devolution::query()
                ->selectRaw('seller_id, MAX(id) as latest_id')
                ->where('entity_id', $entity->id)
                ->where('lottery_id', $lottery->id)
                ->whereIn('seller_id', $sellerIds)
                ->where(function ($sub) use ($reserveIds) {
                    $sub->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
                })
                ->groupBy('seller_id')
                ->pluck('latest_id', 'seller_id');

            $canManage = ! $canReadOnly && $user->canManageEntityDevolutions((int) $entity->id);

            foreach ($sellers as $seller) {
                $sid = (int) $seller->id;
                $stats = $partStats[$sid] ?? ['asignadas' => 0, 'vendidas' => 0, 'disponibles' => 0, 'anuladas' => 0];
                $devueltas = (int) ($returnedBySeller[$sid] ?? 0);
                $pending = round((float) ($pendingBySeller[$sid] ?? 0), 2);
                $totalParticipaciones = $stats['asignadas'] + $devueltas;

                if ($totalParticipaciones === 0 && $pending <= 0) {
                    continue;
                }

                $sellerName = trim(implode(' ', array_filter([$seller->name, $seller->last_name, $seller->last_name2])));
                if ($sellerName === '' && $seller->user) {
                    $sellerName = trim(implode(' ', array_filter([$seller->user->name, $seller->user->last_name, $seller->user->last_name2])));
                }
                if ($sellerName === '') {
                    $sellerName = 'Vendedor #'.$sid;
                }

                $isLiquidated = $stats['disponibles'] === 0 && $pending <= 0.009;
                $estado = $isLiquidated ? 'Liquidado' : 'Pendiente';
                $estadoClass = $isLiquidated ? 'is-active' : 'is-pending';
                $latestDevId = isset($latestDevBySeller[$sid]) ? (int) $latestDevBySeller[$sid] : null;

                $rows[] = [
                    'row_mode' => 'vendedor_directo',
                    'orden_id' => '#VD'.str_pad((string) $sid, 4, '0', STR_PAD_LEFT),
                    'anchor_reserve_id' => $anchorId,
                    'entity_id' => (int) $entity->id,
                    'entity_name' => $entity->name,
                    'seller_id' => $sid,
                    'seller_name' => $sellerName,
                    'province' => $entity->province ?? 'Sin provincia',
                    'city' => $entity->city ?? 'Sin localidad',
                    'lottery_id' => (int) $lottery->id,
                    'lottery_name' => $lottery->name,
                    'numero_label' => $numeroLabel,
                    'importe_num' => round($importeNum, 2),
                    'total_participaciones' => $totalParticipaciones,
                    'vendidas' => $stats['vendidas'],
                    'disponibles' => $stats['disponibles'],
                    'devueltas' => $devueltas,
                    'anuladas' => $stats['anuladas'],
                    'played_expected' => $pending,
                    'pagos_netos' => 0.0,
                    'saldo' => $pending,
                    'saldo_color' => $pending > 0.009 ? 'debt' : 'zero',
                    'estado' => $estado,
                    'estado_class' => $estadoClass,
                    'is_attention' => false,
                    'can_devolution' => $canManage && $stats['disponibles'] > 0,
                    'can_liquidate' => $canManage && $pending > 0.009,
                    'devolution_url' => route('devolutions.create', [
                        'entity_id' => $entity->id,
                        'lottery_id' => $lottery->id,
                        'reserve_id' => $anchorId,
                        'seller_id' => $sid,
                        'tipo' => 'vendedor',
                    ]),
                    'liquidate_url' => route('devolutions.create', [
                        'entity_id' => $entity->id,
                        'lottery_id' => $lottery->id,
                        'reserve_id' => $anchorId,
                        'seller_id' => $sid,
                        'tipo' => 'vendedor',
                        'from' => 'liquidate',
                    ]),
                    'pdf_url' => $latestDevId ? route('devolutions.pdf', $latestDevId) : null,
                    'can_economic' => false,
                    'economic_enabled' => $canManage && $pending > 0.009,
                    'latest_devolution_id' => $latestDevId,
                ];
            }
        }

        usort($rows, function ($a, $b) {
            if (($a['saldo'] > 0.009) !== ($b['saldo'] > 0.009)) {
                return ($a['saldo'] > 0.009) ? -1 : 1;
            }
            return strcasecmp((string) $a['seller_name'], (string) $b['seller_name']);
        });

        return $rows;
    }

    /**
     * Opciones de sorteo/reserva activas para el selector inicial de Entidades.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildEntityReserveOptionsForUser(User $user, ?int $entityFilterId = null): array
    {
        $reservesQuery = Reserve::forUser($user)
            ->where('status', 1)
            ->with(['entity:id,name', 'lottery:id,name'])
            ->orderBy('id');

        $managedIds = $user->devolutionManagedEntityIds();
        if ($managedIds !== null) {
            if ($managedIds === []) {
                return [];
            }
            $reservesQuery->whereIn('entity_id', $managedIds);
        }

        if ($entityFilterId !== null) {
            $reservesQuery->where('entity_id', $entityFilterId);
        }

        $reserves = $reservesQuery->get(['id', 'entity_id', 'lottery_id', 'reservation_numbers']);
        $options = [];
        foreach ($reserves as $reserve) {
            if (! $reserve->entity || ! $reserve->lottery) {
                continue;
            }
            $setIds = Set::query()->where('reserve_id', $reserve->id)->pluck('id')->all();
            if (empty($setIds)) {
                continue;
            }
            $totalPart = Participation::query()->whereIn('set_id', $setIds)->count();
            if ($totalPart <= 0) {
                continue;
            }
            $disponibles = Participation::query()
                ->whereIn('set_id', $setIds)
                ->whereIn('status', ['disponible', 'asignada'])
                ->count();
            $nums = is_array($reserve->reservation_numbers) ? array_values(array_filter($reserve->reservation_numbers, fn ($n) => trim((string) $n) !== '')) : [];
            $options[] = [
                'reserve_id' => (int) $reserve->id,
                'entity_id' => (int) $reserve->entity_id,
                'entity_name' => $reserve->entity->name,
                'lottery_id' => (int) $reserve->lottery_id,
                'lottery_name' => $reserve->lottery->name,
                'numero_label' => ! empty($nums) ? implode(' · ', $nums) : '—',
                'total_participaciones' => $totalPart,
                'disponibles' => $disponibles,
            ];
        }

        return $options;
    }

    /**
     * Situación global consolidada de Entidades respecto a sus Vendedores (foto general).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildConsolidatedSellerDevolutionRows($user, ?int $entityFilterId = null, ?int $reserveFilterId = null): array
    {
        if (! $user) {
            return [];
        }

        $reservesQuery = Reserve::forUser($user)
            ->where('status', 1)
            ->with(['entity:id,name,province,city', 'lottery:id,name,draw_date,deadline_date,ticket_price'])
            ->orderBy('id');

        $managedIds = $user->devolutionManagedEntityIds();
        if ($managedIds !== null) {
            if ($managedIds === []) {
                return [];
            }
            $reservesQuery->whereIn('entity_id', $managedIds);
        }

        if ($entityFilterId !== null) {
            $reservesQuery->where('entity_id', $entityFilterId);
        }
        if ($reserveFilterId !== null) {
            $reservesQuery->where('id', $reserveFilterId);
        }
        if ($reserveFilterId !== null) {
            $reservesQuery->where('id', $reserveFilterId);
        }

        $reserves = $reservesQuery->get(['id', 'entity_id', 'lottery_id', 'reservation_numbers']);
        if ($reserves->isEmpty()) {
            return [];
        }

        $groups = [];
        foreach ($reserves as $reserve) {
            if (! $reserve->entity || ! $reserve->lottery) {
                continue;
            }
            $nums = is_array($reserve->reservation_numbers) ? $reserve->reservation_numbers : [];
            $numKey = Set::normalizeReservationNumbersKey($nums);
            if ($numKey === '') {
                $numKey = 'id:'.$reserve->id;
            }
            $fullKey = $reserve->entity_id.':'.$reserve->lottery_id.':'.$numKey;
            if (! isset($groups[$fullKey])) {
                $groups[$fullKey] = [
                    'anchor_id' => (int) $reserve->id,
                    'reserve_ids' => [],
                    'entity' => $reserve->entity,
                    'lottery' => $reserve->lottery,
                    'numbers' => $nums,
                ];
            }
            $groups[$fullKey]['reserve_ids'][] = (int) $reserve->id;
        }

        $liquidationService = app(SellerLiquidationService::class);
        $canReadOnly = $user->isEntityPanelReadOnly();
        $rows = [];

        foreach ($groups as $group) {
            $entity = $group['entity'];
            $lottery = $group['lottery'];
            $reserveIds = array_values(array_unique($group['reserve_ids']));
            sort($reserveIds);
            $anchorId = $reserveIds[0];

            $sets = Set::query()
                ->whereIn('reserve_id', $reserveIds)
                ->get(['id', 'played_amount', 'donation_amount', 'total_amount']);

            if ($sets->isEmpty()) {
                continue;
            }

            $setIds = $sets->pluck('id')->all();
            $sellerBase = Participation::query()->whereIn('set_id', $setIds)->whereNotNull('seller_id');
            $asignadasVendedores = (clone $sellerBase)->count();
            $vendidas = (clone $sellerBase)->sold()->count();
            $disponibles = (clone $sellerBase)->whereIn('status', ['disponible', 'asignada'])->count();
            $anuladas = Participation::query()->whereIn('set_id', $setIds)->where('status', 'anulada')->count();

            $devueltasVendedores = DevolutionDetail::query()
                ->whereIn('action', ['devolver', 'devolver_vendedor'])
                ->whereHas('devolution', function ($q) use ($entity, $lottery, $reserveIds) {
                    $q->where('entity_id', $entity->id)
                        ->where('lottery_id', $lottery->id)
                        ->whereNotNull('seller_id')
                        ->where(function ($sub) use ($reserveIds) {
                            $sub->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
                        });
                })
                ->count();

            $totalParticipaciones = $asignadasVendedores + $devueltasVendedores;
            if ($totalParticipaciones <= 0 && $anuladas <= 0) {
                continue;
            }

            $firstSet = $sets->first();
            $importeNum = (float) ($firstSet->played_amount ?? 0);

            $pendingAmount = round($liquidationService->sumPendingLiquidationForEntityLottery((int) $entity->id, (int) $lottery->id), 2);
            $saldoColor = $pendingAmount > 0.009 ? 'debt' : 'zero';
            $isLiquidated = $disponibles === 0 && abs($pendingAmount) <= 0.009;
            $estado = $isLiquidated ? 'Liquidado' : 'Pendiente';
            $estadoClass = $isLiquidated ? 'is-active' : 'is-pending';

            $nums = array_values(array_filter($group['numbers'], fn ($n) => trim((string) $n) !== ''));
            $numeroLabel = ! empty($nums) ? implode(' · ', $nums) : '—';
            $latestSellerDevId = Devolution::query()
                ->where('entity_id', $entity->id)
                ->where('lottery_id', $lottery->id)
                ->whereNotNull('seller_id')
                ->where(function ($sub) use ($reserveIds) {
                    $sub->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
                })
                ->orderByDesc('id')
                ->value('id');

            $rows[] = [
                'row_mode' => 'vendedor',
                'orden_id' => '#DV'.str_pad((string) $anchorId, 4, '0', STR_PAD_LEFT),
                'anchor_reserve_id' => $anchorId,
                'reserve_ids' => $reserveIds,
                'entity_id' => (int) $entity->id,
                'entity_name' => $entity->name,
                'province' => $entity->province ?? 'Sin provincia',
                'city' => $entity->city ?? 'Sin localidad',
                'lottery_id' => (int) $lottery->id,
                'lottery_name' => $lottery->name,
                'numero_label' => $numeroLabel,
                'importe_num' => round($importeNum, 2),
                'total_participaciones' => $totalParticipaciones,
                'vendidas' => $vendidas,
                'disponibles' => $disponibles,
                'devueltas' => $devueltasVendedores,
                'anuladas' => $anuladas,
                'played_expected' => $pendingAmount,
                'pagos_netos' => 0.0,
                'saldo' => $pendingAmount,
                'saldo_color' => $saldoColor,
                'estado' => $estado,
                'estado_class' => $estadoClass,
                'is_attention' => false,
                'can_devolution' => ! $canReadOnly && $disponibles > 0,
                'devolution_url' => route('devolutions.create', [
                    'entity_id' => $entity->id,
                    'lottery_id' => $lottery->id,
                    'reserve_id' => $anchorId,
                    'tipo' => 'vendedor',
                ]),
                'can_economic' => ! $canReadOnly,
                'economic_enabled' => ! $isLiquidated,
                'latest_devolution_id' => $latestSellerDevId ? (int) $latestSellerDevId : null,
            ];
        }

        return $rows;
    }

    /**
     * Construye la tabla consolidada de situación actual por Entidad + Sorteo + Inventario/Número.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildConsolidatedDevolutionRows($user, ?int $entityFilterId = null, ?int $reserveFilterId = null): array
    {
        if (! $user) {
            return [];
        }

        $reservesQuery = Reserve::forUser($user)
            ->where('status', 1)
            ->with(['entity:id,name,province,city', 'lottery:id,name,draw_date,deadline_date,ticket_price'])
            ->orderBy('id');

        $managedIds = $user->devolutionManagedEntityIds();
        if ($managedIds !== null) {
            if ($managedIds === []) {
                return [];
            }
            $reservesQuery->whereIn('entity_id', $managedIds);
        }

        if ($entityFilterId !== null) {
            $reservesQuery->where('entity_id', $entityFilterId);
        }
        if ($reserveFilterId !== null) {
            $reservesQuery->where('id', $reserveFilterId);
        }

        $reserves = $reservesQuery->get(['id', 'entity_id', 'lottery_id', 'reservation_numbers']);
        if ($reserves->isEmpty()) {
            return [];
        }

        $groups = [];
        $entityLotteryPoolsCount = [];
        foreach ($reserves as $reserve) {
            if (! $reserve->entity || ! $reserve->lottery) {
                continue;
            }
            $nums = is_array($reserve->reservation_numbers) ? $reserve->reservation_numbers : [];
            $numKey = Set::normalizeReservationNumbersKey($nums);
            if ($numKey === '') {
                $numKey = 'id:'.$reserve->id;
            }
            $elKey = $reserve->entity_id.':'.$reserve->lottery_id;
            $fullKey = $elKey.':'.$numKey;

            if (! isset($groups[$fullKey])) {
                $groups[$fullKey] = [
                    'anchor_id' => (int) $reserve->id,
                    'reserve_ids' => [],
                    'entity' => $reserve->entity,
                    'lottery' => $reserve->lottery,
                    'numbers' => $nums,
                    'el_key' => $elKey,
                ];
                $entityLotteryPoolsCount[$elKey] = ($entityLotteryPoolsCount[$elKey] ?? 0) + 1;
            }
            $groups[$fullKey]['reserve_ids'][] = (int) $reserve->id;
        }

        $daysBeforeDraw = max(1, (int) config('lottery.economic_payment_deadline.days_before_draw', 7));
        $today = now()->startOfDay();
        $decisionsByPair = LotteryDeadlineAdminDecision::query()
            ->get(['entity_id', 'lottery_id'])
            ->mapWithKeys(fn ($d) => [$d->entity_id.':'.$d->lottery_id => true])
            ->all();
        $prizeSettingsByPair = EntityLotteryPrizeSetting::query()
            ->get(['entity_id', 'lottery_id', 'prize_payment_mode', 'mode_locked_at'])
            ->keyBy(fn ($s) => $s->entity_id.':'.$s->lottery_id);

        $canManageEconomic = $user->isSuperAdmin() || $user->isAdministration();
        $rows = [];

        foreach ($groups as $group) {
            $entity = $group['entity'];
            $lottery = $group['lottery'];
            $reserveIds = array_values(array_unique($group['reserve_ids']));
            sort($reserveIds);
            $anchorId = $reserveIds[0];
            $elKey = $group['el_key'];

            $sets = Set::query()
                ->with('reserve:id,reservation_numbers')
                ->whereIn('reserve_id', $reserveIds)
                ->get(['id', 'reserve_id', 'played_amount', 'donation_amount', 'total_participation_amount', 'deadline_date']);

            if ($sets->isEmpty()) {
                continue;
            }

            $setIds = $sets->pluck('id')->all();
            $base = Participation::query()->whereIn('set_id', $setIds);
            $totalPart = (clone $base)->count();
            if ($totalPart <= 0) {
                continue;
            }

            $vendidas = (clone $base)->sold()->count();
            $disponibles = (clone $base)->whereIn('status', ['disponible', 'asignada'])->count();
            $devueltas = (clone $base)->where('status', 'devuelta')->count();
            $anuladas = (clone $base)->where('status', 'anulada')->count();

            $importeNum = (float) ($sets->first()->played_amount ?? 0);
            $effectiveDeadline = $lottery->deadline_date ? $lottery->deadline_date->copy()->startOfDay() : null;

            $setsWithCountsIndex = [];
            foreach ($sets as $set) {
                if ($set->deadline_date) {
                    $setDeadline = \Carbon\Carbon::parse($set->deadline_date)->startOfDay();
                    if (! $effectiveDeadline || $setDeadline->lt($effectiveDeadline)) {
                        $effectiveDeadline = $setDeadline;
                    }
                }
                $fisicasNoDev = Participation::query()
                    ->where('set_id', $set->id)
                    ->where('status', '!=', 'anulada')
                    ->where('status', '!=', 'devuelta')
                    ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                    ->count();
                $digVendidas = Participation::query()
                    ->where('set_id', $set->id)
                    ->sold()
                    ->whereRaw("participation_code LIKE '1D/%'")
                    ->count();
                $setsWithCountsIndex[] = ['set' => $set, 'count' => $fisicasNoDev + $digVendidas];
            }

            $perNumIndex = self::calculatePerNumberLiquidation($setsWithCountsIndex, $lottery);
            $playedExact = $perNumIndex['played_exact'];
            $lotteryExpected = $perNumIndex['total_liquidation'];

            $devQuery = Devolution::query()
                ->where('entity_id', $entity->id)
                ->where('lottery_id', $lottery->id)
                ->whereNull('seller_id')
                ->with('payments');

            if (($entityLotteryPoolsCount[$elKey] ?? 1) > 1) {
                $devQuery->whereIn('reserve_id', $reserveIds);
            } else {
                $devQuery->where(function ($q) use ($reserveIds) {
                    $q->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
                });
            }

            $poolDevolutions = $devQuery->orderByDesc('id')->get();
            $pagosNetos = 0.0;
            foreach ($poolDevolutions as $dev) {
                $pagosNetos += (float) $dev->payments->sum('amount');
            }

            $saldo = round($lotteryExpected - $pagosNetos, 2);
            if ($saldo > 0.009) {
                $saldoColor = 'debt';
            } elseif ($saldo < -0.009) {
                $saldoColor = 'surplus';
            } else {
                $saldo = 0.0;
                $saldoColor = 'zero';
            }

            $isLiquidated = $disponibles === 0 && abs($saldo) <= 0.009;
            $hasDecision = isset($decisionsByPair[$elKey]);
            $isNearDeadline = $effectiveDeadline !== null && $today->copy()->addDays($daysBeforeDraw)->gte($effectiveDeadline);
            $prizeSetting = $prizeSettingsByPair->get($elKey);
            $hasPrizeModeLocked = $prizeSetting !== null && $prizeSetting->mode_locked_at !== null;
            $prizeModeLabel = $prizeSetting?->prize_payment_mode === 'online'
                ? 'Online'
                : ($prizeSetting?->prize_payment_mode === 'presencial' ? 'Presencial' : null);
            $drawDate = $lottery->draw_date ? Carbon::parse($lottery->draw_date)->startOfDay() : null;
            $isDrawDayOrAfter = $drawDate !== null && $today->gte($drawDate);
            $canEditPrizeMode = $user->isSuperAdmin() || ! $isDrawDayOrAfter;

            if ($isLiquidated) {
                $estado = 'Liquidado';
                $estadoClass = 'is-active';
            } elseif (! $hasDecision && $isNearDeadline) {
                $estado = 'Atención';
                $estadoClass = 'is-blocked';
            } else {
                $estado = 'Pendiente';
                $estadoClass = 'is-pending';
            }

            $nums = array_values(array_filter($group['numbers'], fn ($n) => trim((string) $n) !== ''));
            $numeroLabel = ! empty($nums) ? implode(' · ', $nums) : '—';
            $latestDevId = $poolDevolutions->first()?->id;

            $rows[] = [
                'orden_id' => '#DE'.str_pad((string) $anchorId, 4, '0', STR_PAD_LEFT),
                'anchor_reserve_id' => $anchorId,
                'entity_id' => (int) $entity->id,
                'entity_name' => $entity->name,
                'province' => $entity->province ?? 'Sin provincia',
                'city' => $entity->city ?? 'Sin localidad',
                'lottery_id' => (int) $lottery->id,
                'lottery_name' => $lottery->name,
                'numero_label' => $numeroLabel,
                'importe_num' => round($importeNum, 2),
                'total_participaciones' => $totalPart,
                'vendidas' => $vendidas,
                'disponibles' => $disponibles,
                'devueltas' => $devueltas,
                'anuladas' => $anuladas,
                'played_exact' => $playedExact,
                'played_expected' => $lotteryExpected,
                'pagos_netos' => round($pagosNetos, 2),
                'saldo' => $saldo,
                'saldo_color' => $saldoColor,
                'estado' => $estado,
                'estado_class' => $estadoClass,
                'is_attention' => $estado === 'Atención',
                'can_devolution' => $user->canManageEntityDevolutions((int) $entity->id) && $disponibles > 0,
                'devolution_url' => route('devolutions.create', [
                    'entity_id' => $entity->id,
                    'lottery_id' => $lottery->id,
                    'reserve_id' => $anchorId,
                    'tipo' => 'administracion',
                ]),
                'can_economic' => $canManageEconomic,
                'economic_enabled' => $canManageEconomic && ! $isLiquidated,
                'has_prize_mode_locked' => $hasPrizeModeLocked,
                'prize_payment_mode' => $prizeSetting?->prize_payment_mode,
                'prize_mode_label' => $prizeModeLabel,
                'is_draw_day_or_after' => $isDrawDayOrAfter,
                'can_edit_prize_mode' => $canEditPrizeMode,
                'latest_devolution_id' => $latestDevId,
            ];
        }

        usort($rows, function ($a, $b) {
            if ($a['is_attention'] !== $b['is_attention']) {
                return $a['is_attention'] ? -1 : 1;
            }
            return $a['anchor_reserve_id'] <=> $b['anchor_reserve_id'];
        });

        return $rows;
    }

    /**
     * Detecta pares (entidad, sorteo) accesibles por el usuario que tienen el 100% vendido
     * (0 disponibles/asignadas, >0 vendidas) y aún no han cerrado devolución/liquidación.
     *
     * @return array<int, array<string, mixed>>
     */
    private function findFullySoldPendingClosuresForUser($user): array
    {
        if (! $user) {
            return [];
        }

        $reserves = Reserve::forUser($user)
            ->where('status', 1)
            ->with(['entity:id,name', 'lottery:id,name,ticket_price,draw_date'])
            ->get(['id', 'entity_id', 'lottery_id']);

        $pairs = [];
        foreach ($reserves as $r) {
            $key = $r->entity_id . ':' . $r->lottery_id;
            if (! isset($pairs[$key]) && $r->entity && $r->lottery) {
                $pairs[$key] = [
                    'entity' => $r->entity,
                    'lottery' => $r->lottery,
                ];
            }
        }

        $results = [];
        foreach ($pairs as $pair) {
            $entity = $pair['entity'];
            $lottery = $pair['lottery'];

            if (! $user->canManageEntityDevolutions((int) $entity->id)) {
                continue;
            }

            $alreadyClosed = EntityLotteryPrizeSetting::query()
                ->where('entity_id', $entity->id)
                ->where('lottery_id', $lottery->id)
                ->whereNotNull('mode_locked_at')
                ->exists();

            if ($alreadyClosed) {
                continue;
            }

            $sets = Set::forUser($user)
                ->where('entity_id', $entity->id)
                ->whereHas('reserve', fn ($q) => $q->where('lottery_id', $lottery->id))
                ->get();

            if ($sets->isEmpty()) {
                continue;
            }

            $setIds = $sets->pluck('id')->all();
            $base = Participation::query()->whereIn('set_id', $setIds)->where('status', '!=', 'anulada');
            $total = (clone $base)->count();
            $disponibles = (clone $base)->whereIn('status', ['disponible', 'asignada'])->count();
            $vendidas = (clone $base)->sold()->count();

            if ($total <= 0 || $disponibles > 0 || $vendidas <= 0) {
                continue;
            }

            $setsWithCountsPending = [];
            foreach ($sets as $set) {
                $soldInSet = Participation::query()
                    ->where('set_id', $set->id)
                    ->where('status', '!=', 'anulada')
                    ->where('status', '!=', 'devuelta')
                    ->where(function ($q) {
                        $q->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                          ->orWhere('status', 'vendida');
                    })
                    ->count();
                $setsWithCountsPending[] = ['set' => $set, 'count' => $soldInSet];
            }

            $perNumPending = self::calculatePerNumberLiquidation($setsWithCountsPending, $lottery);
            $playedAmount = $perNumPending['played_exact'];
            $liquidationAmount = $perNumPending['total_liquidation'];
            $fullDecimos = $perNumPending['full_decimos_count'];

            $results[] = [
                'entity_id' => (int) $entity->id,
                'entity_name' => $entity->name,
                'lottery_id' => (int) $lottery->id,
                'lottery_name' => $lottery->name,
                'sold_count' => $vendidas,
                'played_amount' => round($playedAmount, 2),
                'liquidation_amount' => round($liquidationAmount, 2),
                'full_decimos_count' => $fullDecimos,
                'close_url' => route('devolutions.create', [
                    'entity_id' => $entity->id,
                    'lottery_id' => $lottery->id,
                    'tipo' => 'administracion',
                    'all_sold' => 1,
                ]),
            ];
        }

        return $results;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        if ($this->currentUser()->isEntityPanelReadOnly()) {
            return redirect()->route('devolutions.index')->with(
                'error',
                'La cuenta de panel de la entidad solo puede consultar devoluciones. Para tramitarlas use el usuario del gestor responsable.'
            );
        }

        $user = $this->currentUser();
        $autoSelectEntityId = \App\Support\PanelSelectionResolver::implicitEntityId($user);
        // Admin/superadmin liquidan cobro; gestor puede finalizar/parcial sin cobro.
        $canLiquidateToAdministration = $user->isSuperAdmin() || $user->isAdministration();
        $canFinalizeEntityToAdministration = $user->canAccessEntityToAdministrationDevolutions(
            $autoSelectEntityId ? (int) $autoSelectEntityId : null
        ) && ! $canLiquidateToAdministration;

        // Atajo desde /devolutions y /devolutions/liquidate: preselección sin cambiar el comportamiento del wizard
        $bootstrapEntityId = (int) $request->query('entity_id', 0) ?: null;
        $bootstrapLotteryId = (int) $request->query('lottery_id', 0) ?: null;
        $bootstrapTipo = (string) $request->query('tipo', '');
        $bootstrapSellerId = (int) $request->query('seller_id', 0) ?: null;
        $bootstrapReserveId = (int) $request->query('reserve_id', 0) ?: null;
        if ($bootstrapEntityId && $user->canAccessEntity($bootstrapEntityId)) {
            $autoSelectEntityId = $bootstrapEntityId;
            if (! $canLiquidateToAdministration) {
                $canFinalizeEntityToAdministration = $user->canFinalizeEntityToAdministration((int) $bootstrapEntityId);
            }
        }
        if ($bootstrapTipo === 'administracion'
            && ! $canLiquidateToAdministration
            && ! $canFinalizeEntityToAdministration) {
            return redirect()->route('devolutions.index')->with(
                'error',
                'No tienes permiso para el ámbito de devolución a administración.'
            );
        }
        $bootstrapEntityName = $bootstrapEntityId
            ? \App\Models\Entity::query()->whereKey($bootstrapEntityId)->value('name')
            : null;
        $bootstrapLotteryName = $bootstrapLotteryId
            ? \App\Models\Lottery::query()->whereKey($bootstrapLotteryId)->value('name')
            : null;
        $bootstrapSellerName = null;
        if ($bootstrapSellerId) {
            $bootstrapSeller = \App\Models\Seller::with('user:id,name,last_name')->find($bootstrapSellerId);
            if ($bootstrapSeller?->user) {
                $bootstrapSellerName = trim(($bootstrapSeller->user->name ?? '').' '.($bootstrapSeller->user->last_name ?? ''));
            }
        }
        $liquidateBootstrap = [
            'entity_id' => $bootstrapEntityId,
            'entity_name' => $bootstrapEntityName,
            'lottery_id' => in_array($bootstrapTipo, ['administracion', 'vendedor'], true) ? $bootstrapLotteryId : $bootstrapLotteryId,
            'lottery_name' => $bootstrapLotteryName,
            'tipo' => in_array($bootstrapTipo, ['administracion', 'vendedor'], true) ? $bootstrapTipo : null,
            'seller_id' => $bootstrapSellerId,
            'seller_name' => $bootstrapSellerName,
            'reserve_id' => $bootstrapReserveId,
            'step' => $request->query('step') === 'liquidacion' ? 'liquidacion' : null,
            'from_liquidate' => $request->query('from') === 'liquidate' || ($bootstrapEntityId && $bootstrapTipo !== ''),
        ];

        return view('devolutions.create', compact(
            'autoSelectEntityId',
            'canLiquidateToAdministration',
            'canFinalizeEntityToAdministration',
            'liquidateBootstrap'
        ));
    }

    /**
     * Escritorio de liquidación entidad→administración (atajo desde el index).
     * No sustituye el wizard: resume y redirige a create para el cierre real.
     */
    public function liquidate(Request $request)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $user = $this->currentUser();
        if (! $user->isSuperAdmin() && ! $user->isAdministration()) {
            return redirect()->route('devolutions.index')->with(
                'error',
                'La liquidación a administración solo la puede tramitar la administración (o superadmin).'
            );
        }

        if ($user->isEntityPanelReadOnly()) {
            return redirect()->route('devolutions.index')->with(
                'error',
                'La cuenta de panel de la entidad solo puede consultar devoluciones.'
            );
        }

        $entityIds = array_values(array_filter(
            $user->accessibleEntityIds(),
            fn ($id) => $user->canViewDevolutionForEntity((int) $id)
                && $user->canManageEntityDevolutions((int) $id)
        ));

        $entities = empty($entityIds)
            ? collect()
            : Entity::query()->whereIn('id', $entityIds)->where('status', 1)->orderBy('name')->get(['id', 'name']);

        $entityId = (int) $request->query('entity_id', 0) ?: null;
        $lotteryId = (int) $request->query('lottery_id', 0) ?: null;
        $desk = null;

        if ($entityId && $lotteryId) {
            if (! in_array($entityId, $entityIds, true)) {
                abort(403, 'No tienes permisos para liquidar esta entidad.');
            }
            $desk = $this->buildAdministrationLiquidateDesk($entityId, $lotteryId);
            if ($desk === null) {
                return redirect()->route('devolutions.liquidate', ['entity_id' => $entityId])
                    ->with('error', 'No se encontró el sorteo o no hay inventario para liquidar.');
            }
        }

        $lotteries = collect();
        if ($entityId && in_array($entityId, $entityIds, true)) {
            $lotteries = Lottery::query()
                ->select(['lotteries.id', 'lotteries.name', 'lotteries.draw_date'])
                ->join('reserves', 'lotteries.id', '=', 'reserves.lottery_id')
                ->where('reserves.entity_id', $entityId)
                ->distinct()
                ->orderByDesc('lotteries.draw_date')
                ->get();
        }

        return view('devolutions.liquidate', compact(
            'entities',
            'entityId',
            'lotteryId',
            'lotteries',
            'desk'
        ));
    }

    /**
     * JSON de la ficha (mismo payload que la vista) para refrescar sin recargar.
     */
    public function liquidateDesk(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $user = $this->currentUser();
        if (! $user->isSuperAdmin() && ! $user->isAdministration()) {
            return response()->json(['success' => false, 'message' => 'Sin permisos.'], 403);
        }

        $entityId = (int) $request->query('entity_id', 0);
        $lotteryId = (int) $request->query('lottery_id', 0);
        if ($entityId <= 0 || $lotteryId <= 0) {
            return response()->json(['success' => false, 'message' => 'Faltan entity_id o lottery_id.'], 422);
        }
        if (! $user->canAccessEntity($entityId) || ! $user->canManageEntityDevolutions($entityId)) {
            return response()->json(['success' => false, 'message' => 'Sin permisos para esta entidad.'], 403);
        }

        $desk = $this->buildAdministrationLiquidateDesk($entityId, $lotteryId);
        if ($desk === null) {
            return response()->json(['success' => false, 'message' => 'Sorteo no encontrado.'], 404);
        }

        return response()->json(['success' => true, 'desk' => $desk]);
    }

    /**
     * Acciones del escritorio Liquidar: Pagado (cierre directo), asumir deuda / anular (modal fecha límite).
     * El wizard de devoluciones (Aceptar / Aceptar y liquidar) se mantiene intacto.
     */
    public function liquidateAction(Request $request, LotteryDeadlineClosureService $closureService)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $user = $this->currentUser();
        if (! $user->isSuperAdmin() && ! $user->isAdministration()) {
            return redirect()->route('devolutions.index')->with('error', 'Sin permisos.');
        }
        if ($user->isEntityPanelReadOnly()) {
            return redirect()->route('devolutions.index')->with('error', 'Cuenta de solo lectura.');
        }

        $validated = $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'lottery_id' => ['required', 'integer', 'exists:lotteries,id'],
            'action' => ['required', 'in:paid,assume,annul'],
        ]);

        $entityId = (int) $validated['entity_id'];
        $lotteryId = (int) $validated['lottery_id'];
        $action = $validated['action'];

        if (! $user->canAccessEntity($entityId) || ! $user->canManageEntityDevolutions($entityId)) {
            abort(403, 'Sin permisos para esta entidad.');
        }

        $desk = $this->buildAdministrationLiquidateDesk($entityId, $lotteryId);
        if ($desk === null) {
            return redirect()->route('devolutions.liquidate', ['entity_id' => $entityId])
                ->with('error', 'No se encontró el sorteo o no hay inventario.');
        }

        if (! empty($desk['blocking_sellers'])) {
            return redirect()->route('devolutions.liquidate', [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
            ])->with('error', 'Todavía hay participaciones asignadas a vendedores; liquida esos vendedores para continuar.');
        }

        try {
            if ($action === 'paid') {
                $closureResult = $closureService->applyPaidLiquidation($entityId, $lotteryId, (int) $user->id, true);
            } else {
                $decision = $action === 'assume'
                    ? LotteryDeadlineAdminDecision::DECISION_ASSUME_DEBT
                    : LotteryDeadlineAdminDecision::DECISION_ANNUL;

                $notes = $action === 'assume'
                    ? 'Escritorio Liquidar: asunción de deuda (inventario pendiente como liquidado / deuda a 0).'
                    : 'Escritorio Liquidar: anulación por impago (misma lógica que modal fecha límite).';

                $closureResult = DB::transaction(function () use ($entityId, $lotteryId, $decision, $user, $notes, $closureService) {
                    LotteryDeadlineAdminDecision::query()->updateOrCreate(
                        [
                            'entity_id' => $entityId,
                            'lottery_id' => $lotteryId,
                        ],
                        [
                            'decision' => $decision,
                            'user_id' => $user->id,
                            'notes' => $notes,
                        ]
                    );

                    // ignoreSetDeadline: permite anticipar el cierre sin esperar al día de la fecha límite
                    return $closureService->applyAdminDecision($entityId, $lotteryId, $decision, true, true);
                });
            }
        } catch (\Throwable $e) {
            Log::error('Error en liquidateAction: '.$e->getMessage(), [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
                'action' => $action,
            ]);

            return redirect()->route('devolutions.liquidate', [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
            ])->with('error', 'No se pudo aplicar la acción: '.$e->getMessage());
        }

        if (($closureResult['stat_key'] ?? null) === 'failed') {
            return redirect()->route('devolutions.liquidate', [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
            ])->with('error', $closureResult['message'] ?? 'Error al procesar el cierre.');
        }

        if (($closureResult['stat_key'] ?? null) === 'skipped') {
            return redirect()->route('devolutions.liquidate', [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
            ])->with('error', $closureResult['message'] ?? 'No había nada pendiente que procesar.');
        }

        $message = match ($action) {
            'paid' => 'Cobro confirmado: liquidación cerrada desde el escritorio y pago registrado.',
            'assume' => 'Deuda asumida: el inventario pendiente se liquidó como vendido y el importe a liquidar queda a 0. Al escanear siguen siendo válidas.',
            default => 'Participaciones pendientes anuladas por impago. Al escanear mostrarán que no son válidas.',
        };

        if (! empty($closureResult['message'])) {
            $message .= ' '.$closureResult['message'];
        }

        return redirect()->route('devolutions.liquidate', [
            'entity_id' => $entityId,
            'lottery_id' => $lotteryId,
        ])->with('success', $message);
    }

    /**
     * Resumen operativo entidad+sorteo para el escritorio Liquidar.
     *
     * @return array<string, mixed>|null
     */
    private function buildAdministrationLiquidateDesk(int $entityId, int $lotteryId): ?array
    {
        $entity = Entity::query()->find($entityId);
        $lottery = Lottery::query()->find($lotteryId);
        if (! $entity || ! $lottery) {
            return null;
        }

        $setIds = Set::forUser(auth()->user())
            ->where('entity_id', $entityId)
            ->where('status', 1)
            ->whereHas('reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $base = Participation::forUser(auth()->user())
            ->whereIn('set_id', $setIds)
            ->where('status', '!=', 'anulada');

        $total = empty($setIds) ? 0 : (clone $base)->count();
        $fisicas = empty($setIds) ? 0 : (clone $base)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->count();
        $digitales = empty($setIds) ? 0 : (clone $base)->whereRaw("participation_code LIKE '1D/%'")->count();
        $vendidas = empty($setIds) ? 0 : (clone $base)->sold()->count();
        $devueltas = empty($setIds) ? 0 : (clone $base)->where('status', 'devuelta')->count();
        $disponibles = empty($setIds) ? 0 : (clone $base)->whereIn('status', ['disponible', 'asignada'])->count();
        $asignadas = empty($setIds) ? 0 : (clone $base)->where('status', 'asignada')->whereNotNull('seller_id')->count();

        // Importe a liquidar (misma idea que liquidar sin devolver: físicas no devueltas + digitales vendidas)
        // Desglose lotería / donativo / a pagar a administración (según LOTTERY_DONATION_RECIPIENT).
        $totalLiquidation = 0.0;
        $lotteryAmount = 0.0;
        $donationAmount = 0.0;
        $pvpAmount = 0.0;
        $liquidatableCount = 0;
        if (! empty($setIds)) {
            $sets = Set::forUser(auth()->user())->whereIn('id', $setIds)->get();
            $setsWithCountsLiq = [];
            foreach ($sets as $set) {
                $fisicasNoDev = Participation::forUser(auth()->user())
                    ->where('set_id', $set->id)
                    ->where('status', '!=', 'anulada')
                    ->where('status', '!=', 'devuelta')
                    ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                    ->count();
                $digVendidas = Participation::forUser(auth()->user())
                    ->where('set_id', $set->id)
                    ->sold()
                    ->whereRaw("participation_code LIKE '1D/%'")
                    ->count();
                $count = $fisicasNoDev + $digVendidas;
                $liquidatableCount += $count;
                $donation = round((float) ($set->donation_amount ?? 0), 2);
                $pvp = round($set->pricePerParticipation(), 2);
                $played = max(0.0, round($pvp - $donation, 2));
                $lotteryAmount += $count * $played;
                $donationAmount += $count * $donation;
                $pvpAmount += $count * $pvp;
                $setsWithCountsLiq[] = ['set' => $set, 'count' => $count];
            }
            $perNumLiq = self::calculatePerNumberLiquidation($setsWithCountsLiq, $lottery);
            $totalLiquidation = $perNumLiq['total_liquidation'];
        }

        $sellerBreakdown = app(SellerLiquidationService::class)
            ->pendingBreakdownForEntityLottery($entityId, $lotteryId);
        $assignedUnsold = (int) array_sum(array_column($sellerBreakdown, 'assigned_unsold'));
        $sellerPendingAmount = round((float) array_sum(array_column($sellerBreakdown, 'pending_amount')), 2);
        $blockingSellers = $assignedUnsold > 0 && $sellerPendingAmount > 0.009;

        // Pools de inventario (reservas agrupadas por números) para atajos al wizard
        $reserves = Reserve::forUser(auth()->user())
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->orderBy('id')
            ->get(['id', 'reservation_numbers']);

        $pools = [];
        foreach ($reserves as $reserve) {
            $nums = $reserve->reservation_numbers;
            $key = Set::normalizeReservationNumbersKey(is_array($nums) ? $nums : []);
            if ($key === '') {
                $key = 'id:'.$reserve->id;
            }
            if (! isset($pools[$key])) {
                $pools[$key] = [
                    'anchor_id' => (int) $reserve->id,
                    'ids' => [],
                    'numbers' => is_array($nums) ? $nums : [],
                ];
            }
            $pools[$key]['ids'][] = (int) $reserve->id;
            if ((int) $reserve->id < (int) $pools[$key]['anchor_id']) {
                $pools[$key]['anchor_id'] = (int) $reserve->id;
            }
        }
        $poolRows = [];
        foreach ($pools as $pool) {
            $count = count(array_unique($pool['ids']));
            $numbersLabel = ! empty($pool['numbers'])
                ? 'Números '.implode(' · ', $pool['numbers'])
                : 'Reserva #'.str_pad((string) $pool['anchor_id'], 5, '0', STR_PAD_LEFT);
            if ($count > 1) {
                $numbersLabel .= ' · inventario unificado ('.$count.' reservas)';
            }
            $poolRows[] = [
                'reserve_id' => $pool['anchor_id'],
                'label' => $numbersLabel,
                'pool_count' => $count,
            ];
        }

        return [
            'entity' => ['id' => $entity->id, 'name' => $entity->name],
            'lottery' => [
                'id' => $lottery->id,
                'name' => $lottery->name,
                'draw_date' => $lottery->draw_date ? Carbon::parse($lottery->draw_date)->format('d/m/Y') : null,
            ],
            'counts' => [
                'total' => $total,
                'fisicas' => $fisicas,
                'digitales' => $digitales,
                'vendidas' => $vendidas,
                'devueltas' => $devueltas,
                'disponibles' => $disponibles,
                'asignadas' => $asignadas,
            ],
            'total_liquidation' => round($totalLiquidation, 2),
            'amounts' => [
                'liquidatable_count' => $liquidatableCount,
                'lottery' => round($lotteryAmount, 2),
                'donation' => round($donationAmount, 2),
                'pvp' => round($pvpAmount, 2),
                'to_administration' => round($totalLiquidation, 2),
            ],
            'blocking_sellers' => $blockingSellers,
            'assigned_unsold_total' => $assignedUnsold,
            'seller_pending_amount' => $sellerPendingAmount,
            'sellers' => $sellerBreakdown,
            'pools' => $poolRows,
            'continue_url' => route('devolutions.create', [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
                'tipo' => 'administracion',
                'from' => 'liquidate',
            ]),
            'wizard_help_url' => route('devolutions.create'),
        ];
    }

    /**
     * Store a newly created resource in storage.
     * Actualizado para soportar devoluciones con o sin vendedor
     */
    public function store(Request $request)
    {
        // Verificar si es una anulación ANTES de iniciar transacción
        if ($request->input('tipo_devolucion') === 'anulacion') {
            return $this->procesarAnulacion($request);
        }

        if ($warning = $this->sellerLiquidationWarningIfAny($request)) {
            return $warning;
        }

        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $tipoReq = $request->input('tipo_devolucion', 'administracion');
        if ($tipoReq !== 'vendedor' && ! $this->currentUser()->isSuperAdmin() && ! $this->currentUser()->isAdministration()) {
            // Importe 0 / vacío no cuenta como cobro: se limpia para no bloquear ni crear apuntes.
            $pagosRaw = collect($request->input('liquidacion.pagos', []));
            $pagosMeaningful = $pagosRaw
                ->filter(fn ($p) => abs((float) ($p['amount'] ?? 0)) > 0.009)
                ->values()
                ->all();
            if ($pagosMeaningful !== []) {
                return response()->json([
                    'success' => false,
                    'message' => 'La entidad no puede registrar apuntes económicos de entidad a administración.',
                ], 403);
            }
            if ($pagosRaw->isNotEmpty()) {
                $liquidacion = $request->input('liquidacion', []);
                $liquidacion['pagos'] = [];
                $request->merge(['liquidacion' => $liquidacion]);
            }
        }

        $forceSync = $request->boolean('force_sync', false);
        // Procesar en background por defecto para evitar bloqueos en UI.
        // Solo ejecutar en síncrono cuando se fuerce explícitamente.
        $runInBackground = !$forceSync;
        if ($runInBackground) {
            if ($resp = $this->validateAdministrationLiquidationLegalRequirements($request)) {
                return $resp;
            }

            $payload = $request->all();
            unset($payload['background']);
            $payload['force_sync'] = true;

            $resourceKey = null;
            if (!empty($payload['set_id'])) {
                $resourceKey = 'set:' . (int) $payload['set_id'];
            } elseif (!empty($payload['entity_id'])) {
                $resourceKey = 'entity:' . (int) $payload['entity_id'];
            }

            $task = app(BackgroundTaskService::class)->createTask(auth()->user(), [
                'type' => BackgroundTask::TYPE_DEVOLUTION,
                'payload' => $payload,
                'entity_id' => isset($payload['entity_id']) ? (int) $payload['entity_id'] : null,
                'set_id' => isset($payload['set_id']) ? (int) $payload['set_id'] : null,
                'resource_key' => $resourceKey,
            ]);

            // Un segundo clic reutiliza la tarea pendiente: no volver a encolar el mismo trabajo.
            if ($task->wasRecentlyCreated) {
                ProcessDevolutionTask::dispatch($task->uuid);
            }

            return response()->json([
                'success' => true,
                'queued' => true,
                'message' => 'Devolución enviada a segundo plano.',
                'task_uuid' => $task->uuid,
                'status' => $task->status,
                'poll_url' => route('background-tasks.show', ['uuid' => $task->uuid]),
            ]);
        }

        $storeLock = null;
        try {
            DB::beginTransaction();

            // Normalizar solo_devolucion para que la validación boolean acepte "true"/"1" del front
            $request->merge([
                'solo_devolucion' => filter_var($request->input('solo_devolucion', false), FILTER_VALIDATE_BOOLEAN)
            ]);

            $data = $request->validate([
                'entity_id' => 'required|exists:entities,id',
                'lottery_id' => 'required|exists:lotteries,id',
                'seller_id' => 'nullable|exists:sellers,id', // Ahora es opcional
                'reserve_id' => 'nullable|exists:reserves,id',
                'set_id' => 'nullable|exists:sets,id', // Para liquidar set completo sin devoluciones
                'solo_devolucion' => 'nullable|boolean', // Solo devolver participaciones, sin liquidar
                'participations' => 'nullable|array',
                'participations.*' => 'nullable|integer|exists:participations,id',
                'return_reason' => 'nullable|string|max:255',
                'liquidacion' => 'required|array',
                'liquidacion.devolver' => 'nullable|array',
                'liquidacion.vender' => 'nullable|array',
                'liquidacion.pagos' => 'nullable|array',
                'liquidacion.pagos.*.payment_method' => 'required_with:liquidacion.pagos.*|string',
                'liquidacion.pagos.*.amount' => 'required_with:liquidacion.pagos.*|numeric',
                'liquidacion.special_prize' => 'nullable|array',
                'liquidacion.special_prize.assignments' => 'nullable|array',
                'prize_payment_mode' => 'nullable|in:presencial,online',
                'online_payer' => 'nullable|in:partilot',
                'presencial_contact' => 'nullable|array',
                'presencial_contact.start_date' => 'nullable|date',
                'presencial_contact.schedule' => 'nullable|string|max:1000',
                'presencial_contact.address' => 'nullable|string|max:255',
                'presencial_contact.city' => 'nullable|string|max:120',
                'presencial_contact.province' => 'nullable|string|max:120',
                'presencial_contact.maps_url' => 'nullable|string|max:500',
                'presencial_contact.phone' => 'nullable|string|max:60',
                'presencial_contact.email' => 'nullable|email|max:150',
                'presencial_contact.notes' => 'nullable|string|max:1000',
                'confirmacion_liquidacion_definitiva' => 'nullable|string|max:255',
            ]);

            $soloDevolucion = !empty($data['solo_devolucion']);
            $tipoDevolucionEarly = (string) $request->input('tipo_devolucion', 'administracion');
            $requiresPrizePaymentMode = ! $soloDevolucion
                && $tipoDevolucionEarly !== 'vendedor'
                && ! $this->administrationSkipsPrizePaymentMode();

            $pagosFingerprint = collect($data['liquidacion']['pagos'] ?? [])
                ->map(fn ($p) => [
                    'm' => (string) ($p['payment_method'] ?? ''),
                    'a' => round((float) ($p['amount'] ?? 0), 2),
                ])
                ->sortBy(fn ($p) => $p['m'].':'.$p['a'])
                ->values()
                ->all();
            $devolverFingerprint = collect($data['liquidacion']['devolver'] ?? $data['participations'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->sort()
                ->values()
                ->all();
            $storeLockKey = sprintf(
                'devolution-store:%d:%d:%d:%d:%s:%s',
                (int) $data['entity_id'],
                (int) $data['lottery_id'],
                (int) ($data['reserve_id'] ?? 0),
                (int) ($data['seller_id'] ?? 0),
                $tipoDevolucionEarly,
                md5(json_encode([$devolverFingerprint, $pagosFingerprint], JSON_THROW_ON_ERROR))
            );
            $storeLock = Cache::lock($storeLockKey, 45);
            if (! $storeLock->get()) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Ya hay una liquidación en curso para este bloque. Espera un momento y no pulses otra vez.',
                ], 409);
            }

            if ($requiresPrizePaymentMode && empty($data['prize_payment_mode'])) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Debes seleccionar la modalidad de pago de premios (presencial u online) antes de liquidar.',
                ], 422);
            }

            if ($resp = $this->validateDefinitiveLiquidationPhrase($request, $requiresPrizePaymentMode)) {
                DB::rollBack();

                return $resp;
            }

            if ($soloDevolucion) {
                $devolver = $data['liquidacion']['devolver'] ?? $data['participations'] ?? [];
                if (empty($devolver) || !is_array($devolver)) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Selecciona al menos una participación para devolver.'
                    ], 422);
                }
            }

            if (!$this->currentUser()->canAccessEntity((int) $data['entity_id'])) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes permisos para gestionar devoluciones de esta entidad'
                ], 403);
            }

            if ($response = $this->devolutionEntityPermissionErrorIfAny((int) $data['entity_id'])) {
                DB::rollBack();

                return $response;
            }

            // Entidad→administración: admin liquida cobro; gestor puede parcial/finalizar sin pagos.
            if ($tipoDevolucionEarly !== 'vendedor') {
                $entityIdGate = (int) $data['entity_id'];
                $actor = $this->currentUser();
                $canLiquidateAdmin = $actor->canLiquidateEntityToAdministration($entityIdGate);
                $canFinalizeEntity = $actor->canFinalizeEntityToAdministration($entityIdGate);
                if (! $canLiquidateAdmin && ! $canFinalizeEntity) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'No tienes permiso para tramitar devoluciones o cierre a administración de esta entidad.',
                    ], 403);
                }
                if (! $canLiquidateAdmin) {
                    $pagosGate = collect($data['liquidacion']['pagos'] ?? [])
                        ->filter(fn ($p) => abs((float) ($p['amount'] ?? 0)) > 0.009)
                        ->values();
                    if ($pagosGate->isNotEmpty()) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'La entidad no puede registrar el cobro a administración. Solo puede devolver o finalizar el cierre; la liquidación económica la hace la administración.',
                        ], 403);
                    }
                    // Pago 0 / ruido: no bloquear el cierre; no persistir apuntes.
                    $data['liquidacion']['pagos'] = [];
                }
            }

            if ($requiresPrizePaymentMode) {
                $lotteryForMode = Lottery::query()->find((int) $data['lottery_id'], ['id', 'draw_date']);
                if (! app(EntityLotteryPrizePaymentService::class)->canChangePrizePaymentMode($this->currentUser(), $lotteryForMode)) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'El plazo para definir o cambiar la forma de pago de premios finalizó al llegar la fecha del sorteo. Solo el Super Administrador puede modificarla.',
                    ], 422);
                }
            }

            // VALIDAR: Si hay seller_id, verificar que pertenezca a la entidad
            if (!empty($data['seller_id'])) {
                if (!$this->currentUser()->canAccessSeller((int) $data['seller_id'])) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'No tienes permisos para gestionar devoluciones de este vendedor'
                    ], 403);
                }

                $seller = Seller::with('entities')->find($data['seller_id']);
                
                if (!$seller || !$seller->belongsToEntity($data['entity_id'])) {
                    DB::rollback();
                    return response()->json([
                        'success' => false,
                        'message' => 'El vendedor seleccionado no pertenece a la entidad especificada'
                    ], 400);
                }
            }

            // Participaciones a devolver: aceptar liquidacion.devolver o, si no viene, el array participations
            $devolverIds = $data['liquidacion']['devolver'] ?? $data['participations'] ?? [];
            $devolverIds = is_array($devolverIds) ? $devolverIds : [];
            $venderIds = $data['liquidacion']['vender'] ?? [];
            $venderIds = is_array($venderIds) ? $venderIds : [];

            // VALIDAR: Rechazar participaciones anuladas
            $allParticipationIds = array_merge($devolverIds, $venderIds);
            
            if (!empty($allParticipationIds)) {
                $anuladas = Participation::forUser(auth()->user())
                    ->whereIn('id', $allParticipationIds)
                    ->where('status', 'anulada')
                    ->get()
                    ->map(fn ($p) => $p->display_participation_code)
                    ->toArray();
                
                if (!empty($anuladas)) {
                    DB::rollback();
                    return response()->json([
                        'success' => false,
                        'message' => 'No se pueden procesar participaciones anuladas: ' . implode(', ', $anuladas)
                    ], 400);
                }
            }

            // Participaciones a devolver: solo permitir asignada o disponible (nunca vendida ni pagada)
            $requestedToReturn = $devolverIds;
            $allowedToReturn = Participation::forUser(auth()->user())
                ->whereIn('id', $requestedToReturn)
                ->whereIn('status', ['asignada', 'disponible'])
                ->pluck('id')
                ->toArray();
            $vendidasOPagadas = array_diff($requestedToReturn, $allowedToReturn);
            if (!empty($vendidasOPagadas)) {
                $codigos = Participation::forUser(auth()->user())
                    ->whereIn('id', $vendidasOPagadas)
                    ->get()
                    ->map(fn ($p) => $p->display_participation_code)
                    ->toArray();
                DB::rollback();
                return response()->json([
                    'success' => false,
                    'message' => 'No se pueden devolver participaciones ya vendidas o pagadas: ' . implode(', ', $codigos)
                ], 400);
            }
            $participationsToReturn = $allowedToReturn;
            $tipoDevolucion = $request->input('tipo_devolucion');

            // Entidad→admin: no aceptar digitales en la selección manual (van al auto-return del pool).
            if ($tipoDevolucion !== 'vendedor' && ! empty($participationsToReturn)) {
                $digitalManualIds = Participation::forUser(auth()->user())
                    ->whereIn('id', $participationsToReturn)
                    ->whereRaw("participation_code LIKE '1D/%'")
                    ->pluck('id')
                    ->all();
                if ($digitalManualIds !== []) {
                    $participationsToReturn = array_values(array_diff(
                        array_map('intval', $participationsToReturn),
                        array_map('intval', $digitalManualIds)
                    ));
                }
            }

            // Calcular participaciones a vender
            $participationsToSell = [];
            $sellerIdForSell = $data['seller_id'] ?? null;
            if ($tipoDevolucion === 'vendedor' && !empty($participationsToReturn) && $sellerIdForSell) {
                // Devolución vendedor: solo las FÍSICAS no devueltas se marcan como vendida (las digitales no vendidas se devuelven aparte)
                $participations = Participation::forUser(auth()->user())
                    ->whereIn('id', $participationsToReturn)->get();
                $setIds = $participations->pluck('set_id')->unique()->toArray();
                foreach ($setIds as $setId) {
                    $returnedInSet = $participations->where('set_id', $setId)->pluck('id')->toArray();
                    $allSellerInSet = Participation::forUser(auth()->user())
                        ->where('set_id', $setId)
                        ->where('seller_id', $sellerIdForSell)
                        ->where('status', '!=', 'anulada')
                        ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                        ->pluck('id')
                        ->toArray();
                    $toSellInSet = array_values(array_diff($allSellerInSet, $returnedInSet));
                    $participationsToSell = array_merge($participationsToSell, $toSellInSet);
                }
            }
            // Caso 1: No hay participaciones a devolver pero hay set_id (liquidar set completo)
            elseif (empty($participationsToReturn) && isset($data['set_id'])) {
                $setId = $data['set_id'];

                Set::forUser(auth()->user())->findOrFail($setId);
                $query = Participation::forUser(auth()->user())
                    ->where('set_id', $setId)
                    ->whereIn('status', ['disponible', 'asignada', 'vendida'])
                    ->where('status', '!=', 'anulada')
                    ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')");
                if ($tipoDevolucion === 'vendedor' && !empty($data['seller_id'])) {
                    $query->where('seller_id', $data['seller_id']);
                }
                $participationsToSell = $query->pluck('id')->toArray();
            }
            // Caso 1b: No hay participaciones a devolver pero hay reserve_id (liquidar pool de inventario, reservas hermanas incluidas)
            elseif (empty($participationsToReturn) && !empty($data['reserve_id']) && $tipoDevolucion !== 'vendedor') {
                $reserveIdForSell = (int) $data['reserve_id'];
                $reserve = Reserve::forUser(auth()->user())->find($reserveIdForSell);
                if ($reserve && $reserve->lottery_id == ($data['lottery_id'] ?? null)) {
                    $setIdsReserve = $this->setIdsForReserveInventoryPool($reserveIdForSell);
                    $queryReserve = Participation::forUser(auth()->user())
                        ->whereIn('set_id', $setIdsReserve)
                        ->whereIn('status', ['disponible', 'asignada'])
                        ->where('status', '!=', 'anulada')
                        ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')");
                    $participationsToSell = $queryReserve->pluck('id')->toArray();
                }
            }
            // Caso 2: Hay participaciones a devolver. Entidad→admin: el resto del pool (hermanas incluidas) se marca vendida. Vendedor→entidad: solo se devuelven las seleccionadas.
            elseif (!empty($participationsToReturn) && $tipoDevolucion !== 'vendedor') {
                $participations = Participation::forUser(auth()->user())
                    ->whereIn('id', $participationsToReturn)->get();
                $returnedIds = $participations->pluck('id')->toArray();
                // Si hay reserve_id: considerar todos los sets del pool de inventario para "vender" el resto
                $setIdsToProcess = [];
                if (!empty($data['reserve_id'])) {
                    $setIdsToProcess = $this->setIdsForReserveInventoryPool((int) $data['reserve_id']);
                }
                if (empty($setIdsToProcess)) {
                    $setIdsToProcess = $participations->pluck('set_id')->unique()->toArray();
                }
                foreach ($setIdsToProcess as $setId) {
                    $returnedInSet = $participations->where('set_id', $setId)->pluck('id')->toArray();
                    $allInSet = Participation::forUser(auth()->user())
                        ->where('set_id', $setId)
                        ->whereIn('status', ['disponible', 'asignada'])
                        ->where('status', '!=', 'anulada')
                        ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                        ->pluck('id')
                        ->toArray();
                    $toSellInSet = array_diff($allInSet, $returnedInSet);
                    $participationsToSell = array_merge($participationsToSell, $toSellInSet);
                }
            }

            // Vendedor→entidad: las no devueltas se quedan asignadas (no se marcan como vendida)
            if ($tipoDevolucion === 'vendedor') {
                $participationsToSell = [];
            }
            // Solo devolución: no marcar ninguna como vendida ni liquidar
            if ($soloDevolucion) {
                $participationsToSell = [];
            }

            $now = Carbon::now();
            $userId = auth()->id();

            // Calcular total real del set/s y liquidación (misma lógica que getLiquidationSummary)
            $totalParticipations = 0;
            $totalLiquidation = 0.0;
            $adminSetsWithCountsStore = [];

            if (empty($participationsToReturn) && isset($data['set_id'])) {
                $setId = (int) $data['set_id'];
                $set = Set::forUser(auth()->user())->find($setId);
                if ($set) {
                    $baseCount = Participation::forUser(auth()->user())
                        ->where('set_id', $setId)
                        ->where('status', '!=', 'anulada');
                    if ($tipoDevolucion === 'vendedor' && !empty($data['seller_id'])) {
                        $baseCount->where('seller_id', $data['seller_id']);
                    }
                    $totalInSet = $baseCount->count();
                    $price = self::liquidationUnitPrice($set, $tipoDevolucion);
                    $totalParticipations = $totalInSet;
                    if ($tipoDevolucion === 'vendedor' && !empty($data['seller_id'])) {
                        $totalLiquidation = $totalInSet * $price;
                    } else {
                        // Entidad→admin: físicas no devueltas + digitales SOLO vendidas (precio según LOTTERY_DONATION_RECIPIENT)
                        $fisicasNoDevueltas = Participation::forUser(auth()->user())
                            ->where('set_id', $setId)
                            ->where('status', '!=', 'anulada')
                            ->where('status', '!=', 'devuelta')
                            ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                            ->count();
                        $digitalesVendidas = Participation::forUser(auth()->user())
                            ->where('set_id', $setId)
                            ->sold()
                            ->whereRaw("participation_code LIKE '1D/%'")
                            ->count();
                        $totalLiquidation = ($fisicasNoDevueltas + $digitalesVendidas) * $price;
                        $adminSetsWithCountsStore[] = ['set' => $set, 'count' => $fisicasNoDevueltas + $digitalesVendidas];
                    }
                }
            } elseif (empty($participationsToReturn) && !empty($data['reserve_id']) && $tipoDevolucion !== 'vendedor') {
                // Liquidar todo el pool de inventario (reservas hermanas con mismos números)
                $reserveIdCalc = (int) $data['reserve_id'];
                $reserveCalc = Reserve::forUser(auth()->user())->find($reserveIdCalc);
                if ($reserveCalc && $reserveCalc->lottery_id == ($data['lottery_id'] ?? null)) {
                    $setsReserve = Set::forUser(auth()->user())
                        ->whereIn('id', $this->setIdsForReserveInventoryPool($reserveIdCalc))
                        ->orderBy('set_number')
                        ->orderBy('id')
                        ->get();
                    foreach ($setsReserve as $set) {
                        // Entidad→admin: físicas no devueltas (incluye ya vendidas) + digitales SOLO vendidas
                        $fisicas = Participation::forUser(auth()->user())
                            ->where('set_id', $set->id)
                            ->where('status', '!=', 'anulada')
                            ->where('status', '!=', 'devuelta')
                            ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                            ->count();
                        $digitalesVendidas = Participation::forUser(auth()->user())
                            ->where('set_id', $set->id)
                            ->sold()
                            ->whereRaw("participation_code LIKE '1D/%'")
                            ->count();
                        $count = $fisicas + $digitalesVendidas;
                        $price = self::administrationLiquidationUnitPrice($set);
                        $totalParticipations += $count;
                        $totalLiquidation += $count * $price;
                        $adminSetsWithCountsStore[] = ['set' => $set, 'count' => $count];
                    }
                }
            } elseif (empty($participationsToReturn) && $tipoDevolucion === 'vendedor' && !empty($data['seller_id']) && !empty($data['lottery_id'])) {
                // Vendedor sin devoluciones: snapshot de lo que sigue a su cargo (reserva o sorteo completo).
                $settlementService = app(SellerSettlementRegistrationService::class);
                $eligible = $settlementService->eligibleParticipations((int) $data['seller_id'], (int) $data['lottery_id']);
                if (! empty($data['reserve_id'])) {
                    $setIdsReserve = $this->setIdsForReserveInventoryPool((int) $data['reserve_id'], false);
                    $eligible = $eligible->whereIn('set_id', $setIdsReserve)->values();
                } elseif (! empty($data['set_id'])) {
                    $eligible = $eligible->where('set_id', (int) $data['set_id'])->values();
                }
                $totalParticipations = $eligible->count();
                $totalLiquidation = round((float) $eligible->sum(
                    fn ($p) => SellerSettlementRegistrationService::participationPrice($p)
                ), 2);
            } elseif (!empty($participationsToReturn)) {
                $participations = Participation::forUser(auth()->user())
                    ->whereIn('id', $participationsToReturn)->get();
                $setIds = $participations->pluck('set_id')->unique()->toArray();
                // Entidad→admin con reserve_id: liquidación sobre todo el pool de inventario
                if ($tipoDevolucion !== 'vendedor' && !empty($data['reserve_id'])) {
                    $setIds = $this->setIdsForReserveInventoryPool((int) $data['reserve_id']);
                }
                $sellerIdForCalc = $data['seller_id'] ?? null;
                foreach ($setIds as $setId) {
                    $set = Set::forUser(auth()->user())->find($setId);
                    if (!$set) {
                        continue;
                    }
                    $totalInSet = Participation::forUser(auth()->user())
                        ->where('set_id', $setId)
                        ->where('status', '!=', 'anulada')
                        ->count();
                    $returnedInSet = $participations->where('set_id', $setId)->count();
                    $price = self::liquidationUnitPrice($set, $tipoDevolucion);
                    $totalParticipations += $totalInSet;
                    if ($tipoDevolucion === 'vendedor' && $sellerIdForCalc) {
                        $totalSellerInSet = Participation::forUser(auth()->user())
                            ->where('set_id', $setId)
                            ->where('seller_id', $sellerIdForCalc)
                            ->where('status', '!=', 'anulada')
                            ->count();
                        $remainingWithSeller = max(0, $totalSellerInSet - $returnedInSet);
                        $totalLiquidation += $remainingWithSeller * $price;
                    } else {
                        // Entidad→admin: físicas no devueltas + digitales SOLO vendidas (precio según LOTTERY_DONATION_RECIPIENT)
                        $fisicasInSet = Participation::forUser(auth()->user())
                            ->where('set_id', $setId)
                            ->where('status', '!=', 'anulada')
                            ->where('status', '!=', 'devuelta')
                            ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                            ->count();
                        $returnedFisicasInSet = $participations->where('set_id', $setId)
                            ->filter(fn ($p) => $p->participation_code === null || !str_starts_with((string) $p->participation_code, '1D/'))
                            ->count();
                        $toLiquidateFisicas = max(0, $fisicasInSet - $returnedFisicasInSet);
                        $digitalesVendidasInSet = Participation::forUser(auth()->user())
                            ->where('set_id', $setId)
                            ->sold()
                            ->whereRaw("participation_code LIKE '1D/%'")
                            ->count();
                        $totalLiquidation += ($toLiquidateFisicas + $digitalesVendidasInSet) * $price;
                        $adminSetsWithCountsStore[] = ['set' => $set, 'count' => $toLiquidateFisicas + $digitalesVendidasInSet];
                    }
                }
                if ($tipoDevolucion === 'vendedor') {
                    // En el registro: total participaciones = las que se liquidan (quedan con vendedor); el detalle de devolución ya tiene las devueltas
                    $totalParticipations = (int) round($totalLiquidation / ($price ?? 1)) ?: count($participationsToReturn);
                    if ($sellerIdForCalc && count($setIds) > 0) {
                        $totalParticipations = 0;
                        foreach ($setIds as $setId) {
                            $totalSellerInSet = Participation::forUser(auth()->user())
                                ->where('set_id', $setId)
                                ->where('seller_id', $sellerIdForCalc)
                                ->where('status', '!=', 'anulada')
                                ->count();
                            $returnedInSet = $participations->where('set_id', $setId)->count();
                            $totalParticipations += max(0, $totalSellerInSet - $returnedInSet);
                        }
                    }
                }
            } else {
                // Sin set ni participaciones a devolver: usar conteo de las procesadas
                $totalParticipations = count($participationsToReturn) + count($participationsToSell);
                $totalLiquidation = 0;
            }

            // Vendedor: importe y pendiente siempre a nivel sorteo (tras las devoluciones de esta operación).
            if ($tipoDevolucion !== 'vendedor' && ! empty($data['lottery_id'])) {
                $lotteryForRound = Lottery::find((int) $data['lottery_id'], ['id', 'ticket_price']);
                if ($adminSetsWithCountsStore !== []) {
                    $perNumStore = self::calculatePerNumberLiquidation($adminSetsWithCountsStore, $lotteryForRound);
                    $totalLiquidation = $perNumStore['total_liquidation'];
                } else {
                    $totalLiquidation = self::roundUpToDecimo($totalLiquidation, $lotteryForRound);
                }
            }

            if ($tipoDevolucion === 'vendedor' && ! empty($data['seller_id']) && ! empty($data['lottery_id'])) {
                $storeReserveIds = ! empty($data['reserve_id'])
                    ? $this->reserveIdsForInventoryPool((int) $data['reserve_id'])
                    : null;
                $sellerMoney = $this->sellerLiquidationPaymentFields(
                    'vendedor',
                    $data['seller_id'],
                    $data['lottery_id'],
                    0,
                    $participationsToReturn,
                    true,
                    $storeReserveIds
                );
                $totalLiquidation = (float) $sellerMoney['total_liquidation'];
                $totalParticipations = app(SellerSettlementRegistrationService::class)
                    ->eligibleParticipations((int) $data['seller_id'], (int) $data['lottery_id'], $storeReserveIds)
                    ->reject(fn ($p) => in_array((int) $p->id, array_map('intval', $participationsToReturn), true))
                    ->count();
            }

            $refundToSeller = 0.0;
            if ($tipoDevolucion === 'vendedor' && ! empty($data['seller_id'])) {
                $storeReserveIdsForPaid = ! empty($data['reserve_id'])
                    ? $this->reserveIdsForInventoryPool((int) $data['reserve_id'])
                    : null;
                $alreadyPaidBySeller = round(
                    app(SellerSettlementRegistrationService::class)->previousPaid((int) $data['seller_id'], (int) $data['lottery_id'], $storeReserveIdsForPaid),
                    2
                );
                $refundToSeller = max(0.0, round($alreadyPaidBySeller - (float) $totalLiquidation, 2));
            }

            if ($soloDevolucion) {
                $totalLiquidation = 0;
                $refundToSeller = 0.0;
            }

            // AUD-056: los pagos deben cuadrar con lo pendiente (o con el reembolso por fianza si ya pagó de más).
            // Cierre de gestor entidad→admin: sin cobro; la deuda queda pendiente para administración.
            $isEntityFinalizeWithoutPay = $tipoDevolucion !== 'vendedor'
                && $tipoDevolucion !== 'anulacion'
                && ! $this->currentUser()->canLiquidateEntityToAdministration((int) $data['entity_id'])
                && $this->currentUser()->canFinalizeEntityToAdministration((int) $data['entity_id']);

            if (! $soloDevolucion && ! $isEntityFinalizeWithoutPay) {
                $pagosSum = round((float) collect($data['liquidacion']['pagos'] ?? [])->sum(fn ($p) => max(0, (float) ($p['amount'] ?? 0))), 2);
                $expectedPay = round((float) $totalLiquidation, 2);
                if ($tipoDevolucion === 'vendedor' && ! empty($data['seller_id'])) {
                    $alreadyPaid = app(SellerSettlementRegistrationService::class)->previousPaid((int) $data['seller_id'], (int) $data['lottery_id']);
                    $expectedPay = $refundToSeller > 0.009
                        ? $refundToSeller
                        : max(0, round($expectedPay - $alreadyPaid, 2));
                } elseif ($tipoDevolucion !== 'vendedor' && $tipoDevolucion !== 'anulacion' && ! empty($data['entity_id']) && ! empty($data['lottery_id'])) {
                    $adminReservePoolIds = ! empty($data['reserve_id'])
                        ? $this->reserveIdsForInventoryPool((int) $data['reserve_id'])
                        : [];
                    $alreadyPaidAdmin = $this->entityAdministrationNetPaid((int) $data['entity_id'], (int) $data['lottery_id'], $adminReservePoolIds);
                    $expectedPay = max(0, round($expectedPay - $alreadyPaidAdmin, 2));
                }
                if ($expectedPay > 0.009 && abs($pagosSum - $expectedPay) > 0.009) {
                    DB::rollBack();

                    $label = $refundToSeller > 0.009 ? 'el reembolso a devolver al vendedor' : 'lo pendiente';

                    return response()->json([
                        'success' => false,
                        'message' => 'La suma de los importes ('.number_format($pagosSum, 2, ',', '.').' €) debe coincidir con '.$label.' ('.number_format($expectedPay, 2, ',', '.').' €).',
                    ], 422);
                }
                if ($expectedPay <= 0.009 && $pagosSum > 0.009) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'Esta liquidación es de 0,00 €: no registres pagos, o usa solo devolución.',
                    ], 422);
                }
            }

            // Premio especial (serie/fracción): solo entidad→administración; nunca en devolución de vendedor.
            $specialPrizeRequirement = $this->specialPrizeRequirementForTipo($tipoDevolucion, (int) $data['lottery_id']);
            $specialPrizeSettlement = null;
            if (! $soloDevolucion && $tipoDevolucion !== 'vendedor' && $tipoDevolucion !== 'anulacion') {
                $specialPrizeRaw = $data['liquidacion']['special_prize'] ?? null;
                $shouldValidateSpecialPrize = ($specialPrizeRequirement['required'] ?? false)
                    || (is_array($specialPrizeRaw) && ! empty($specialPrizeRaw['assignments']));

                $setIdsForSpecialPrize = [];
                if (! empty($data['reserve_id'])) {
                    $setIdsForSpecialPrize = $this->setIdsForReserveInventoryPool((int) $data['reserve_id']);
                } elseif (! empty($data['set_id'])) {
                    $setIdsForSpecialPrize = [(int) $data['set_id']];
                } else {
                    $setIdsForSpecialPrize = Participation::forUser(auth()->user())
                        ->whereIn('id', array_merge($participationsToReturn, $participationsToSell))
                        ->pluck('set_id')
                        ->unique()
                        ->filter()
                        ->values()
                        ->all();
                }

                $specialPrizeUnits = $this->computeAdministrationSpecialPrizeUnits($setIdsForSpecialPrize);
                $requiredFractionsForSpecialPrize = (int) $specialPrizeUnits['count'];

                if ($shouldValidateSpecialPrize) {
                    $specialPrizeValidation = $this->validateSpecialPrizeSettlementData(
                        $specialPrizeRaw,
                        $specialPrizeRequirement,
                        $requiredFractionsForSpecialPrize,
                        (float) $specialPrizeUnits['amount']
                    );
                    if (! $specialPrizeValidation['valid']) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => $specialPrizeValidation['message'] ?? 'Debes completar la asignación del premio especial para continuar.',
                        ], 422);
                    }
                    $specialPrizeSettlement = $specialPrizeValidation['normalized'];
                }
            }

            $reserveIdToPersist = $this->resolveReserveIdForStore(
                $data,
                array_values(array_unique(array_merge(
                    array_map('intval', $participationsToReturn ?? []),
                    array_map('intval', $participationsToSell ?? [])
                )))
            );

            $pagosNuevos = collect($data['liquidacion']['pagos'] ?? [])
                ->sum(fn ($p) => max(0, (float) ($p['amount'] ?? 0)));
            $sinMovimientos = empty($participationsToReturn)
                && empty($participationsToSell)
                && $pagosNuevos <= 0.009;

            // No guardar cascarones vacíos (0 participaciones / 0 € / sin detalle).
            if ($sinMovimientos && $totalParticipations <= 0 && $totalLiquidation <= 0.009) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'No hay nada que registrar: sin participaciones, sin importe y sin pagos.',
                ], 422);
            }

            $devolutionNotes = 'Devolución procesada automáticamente';
            if ($tipoDevolucion === 'vendedor' && $refundToSeller > 0.009) {
                $devolutionNotes = 'Devolución de vendedor con reembolso de fianza/adelanto: '.number_format($refundToSeller, 2, ',', '.').' €.';
            } elseif ($tipoDevolucion === 'vendedor' && $sinMovimientos && $totalLiquidation > 0.009) {
                $alreadyPaidNote = ! empty($data['seller_id'])
                    ? round(app(SellerSettlementRegistrationService::class)->previousPaid((int) $data['seller_id'], (int) $data['lottery_id']), 2)
                    : 0.0;
                $devolutionNotes = 'Confirmación de liquidación de vendedor sin movimientos. '
                    .'Importe a cargo: '.number_format($totalLiquidation, 2, ',', '.').' €. '
                    .'Pagos previos del vendedor en el sorteo: '.number_format($alreadyPaidNote, 2, ',', '.').' €.';
            }

            // Crear registro de devolución
            $devolution = Devolution::create([
                'entity_id' => $data['entity_id'],
                'lottery_id' => $data['lottery_id'],
                'reserve_id' => $reserveIdToPersist,
                'seller_id' => $data['seller_id'] ?? null,
                'user_id' => $userId,
                'total_participations' => $totalParticipations,
                'total_liquidation' => $totalLiquidation,
                'return_reason' => $data['return_reason'] ?? 'Devolución de entidad a administración',
                'devolution_date' => $now->format('Y-m-d'),
                'devolution_time' => $now->format('H:i:s'),
                'status' => 'procesada',
                'notes' => $devolutionNotes,
                'special_prize_settlement' => $specialPrizeSettlement,
            ]);

            // Procesar participaciones a devolver
            if (!empty($participationsToReturn)) {
                // USAR MODELO ELOQUENT para disparar el Observer
                $participationsToUpdateReturn = Participation::forUser(auth()->user())
                    ->whereIn('id', $participationsToReturn)->get();

                foreach ($participationsToUpdateReturn as $participation) {
                    if ($tipoDevolucion === 'vendedor' && !empty($data['seller_id'])) {
                        // Devolución de vendedor a entidad: dejar la participación disponible y sin vendedor
                        $participation->update([
                            'status' => 'disponible',
                            'seller_id' => null,
                            'return_date' => $now->format('Y-m-d'),
                            'return_time' => $now->format('H:i:s'),
                            'return_reason' => $data['return_reason'] ?? 'Devolución de vendedor a entidad',
                            'returned_by' => $userId,
                        ]);

                        DevolutionDetail::create([
                            'devolution_id' => $devolution->id,
                            'participation_id' => $participation->id,
                            'action' => 'devolver_vendedor'
                        ]);
                    } else {
                        // Devolución de entidad a administración (comportamiento existente)
                        $participation->update([
                            'status' => 'devuelta',
                            'return_date' => $now->format('Y-m-d'),
                            'return_time' => $now->format('H:i:s'),
                            'return_reason' => $data['return_reason'] ?? 'Devolución de entidad a administración',
                            'returned_by' => $userId,
                        ]);

                        // Crear detalle de devolución
                        DevolutionDetail::create([
                            'devolution_id' => $devolution->id,
                            'participation_id' => $participation->id,
                            'action' => 'devolver'
                        ]);
                    }
                }
            }

            // Entidad→admin: digitales no vendidas solo se auto-devuelven al LIQUIDAR.
            // En devolución parcial (Aceptar / solo_devolucion) se dejan disponibles para seguir vendiendo.
            $reserveIdForDigital = $data['reserve_id'] ?? null;
            if ($reserveIdForDigital === null && !empty($participationsToReturn)) {
                $firstSetId = Participation::forUser(auth()->user())->whereIn('id', $participationsToReturn)->value('set_id');
                if ($firstSetId) {
                    $reserveIdForDigital = Set::forUser(auth()->user())->find($firstSetId)?->reserve_id;
                }
            }
            if ($reserveIdForDigital === null && !empty($data['set_id'])) {
                $reserveIdForDigital = Set::forUser(auth()->user())->find((int) $data['set_id'])?->reserve_id;
            }
            if (! $soloDevolucion && $tipoDevolucion !== 'vendedor' && $reserveIdForDigital && !empty($data['entity_id']) && !empty($data['lottery_id'])) {
                $setIdsReserve = $this->setIdsForReserveInventoryPool((int) $reserveIdForDigital);
                if (!empty($setIdsReserve)) {
                    $digitalEntityToReturn = Participation::forUser(auth()->user())
                        ->whereIn('set_id', $setIdsReserve)
                        ->where('entity_id', $data['entity_id'])
                        ->whereRaw("participation_code LIKE '1D/%'")
                        ->whereIn('status', ['asignada', 'disponible'])
                        ->where('status', '!=', 'anulada')
                        ->pluck('id')
                        ->toArray();
                    $digitalEntityToReturn = array_diff($digitalEntityToReturn, $participationsToReturn ?? []);
                    if (!empty($digitalEntityToReturn)) {
                        $digitalEntityUpdate = Participation::forUser(auth()->user())->whereIn('id', $digitalEntityToReturn)->get();
                        foreach ($digitalEntityUpdate as $participation) {
                            $participation->update([
                                'status' => 'devuelta',
                                'return_date' => $now->format('Y-m-d'),
                                'return_time' => $now->format('H:i:s'),
                                'return_reason' => $data['return_reason'] ?? 'Devolución de entidad a administración (digitales no vendidas)',
                                'returned_by' => $userId,
                            ]);
                            DevolutionDetail::create([
                                'devolution_id' => $devolution->id,
                                'participation_id' => $participation->id,
                                'action' => 'devolver',
                            ]);
                        }
                    }
                }
            }

            // Devolución vendedor: participaciones DIGITALES no vendidas de ese vendedor se marcan como devueltas (no se liquidan)
            $digitalToReturnIds = [];
            if ($tipoDevolucion === 'vendedor' && $sellerIdForSell && !empty($data['entity_id']) && !empty($data['lottery_id'])) {
                $digitalToReturnIds = Participation::forUser(auth()->user())
                    ->where('seller_id', $sellerIdForSell)
                    ->where('entity_id', $data['entity_id'])
                    ->whereRaw("participation_code LIKE '1D/%'")
                    ->whereIn('status', ['asignada', 'disponible'])
                    ->where('status', '!=', 'anulada')
                    ->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $data['lottery_id']))
                    ->pluck('id')
                    ->toArray();
            }
            if (!empty($digitalToReturnIds)) {
                $digitalToUpdate = Participation::forUser(auth()->user())->whereIn('id', $digitalToReturnIds)->get();
                foreach ($digitalToUpdate as $participation) {
                    $participation->update([
                        'status' => 'disponible',
                        'seller_id' => null,
                        'return_date' => $now->format('Y-m-d'),
                        'return_time' => $now->format('H:i:s'),
                        'return_reason' => $data['return_reason'] ?? 'Devolución de participaciones digitales no vendidas',
                        'returned_by' => $userId,
                    ]);
                    DevolutionDetail::create([
                        'devolution_id' => $devolution->id,
                        'participation_id' => $participation->id,
                        'action' => 'devolver_vendedor',
                    ]);
                }
            }

            // Procesar participaciones a vender (solo FÍSICAS no devueltas; las digitales no vendidas ya se devolvieron arriba)
            if (!empty($participationsToSell)) {
                // USAR MODELO ELOQUENT para disparar el Observer
                $participationsToUpdateSell = Participation::with('set')
                    ->forUser(auth()->user())
                    ->whereIn('id', $participationsToSell)->get();
                
                foreach ($participationsToUpdateSell as $participation) {
                    $saleAmount = $participation->set ? self::pricePerParticipationSet($participation->set) : 0;
                    // No limpiar buyer_name ni datos del comprador si ya tienen valor (digitalización previa)
                    $participation->update([
                        'status' => 'vendida',
                        'sale_date' => $now->format('Y-m-d'),
                        'sale_time' => $now->format('H:i:s'),
                        'sale_amount' => $saleAmount,
                        'notes' => 'Liquidación automática',
                    ]);

                    DevolutionDetail::create([
                        'devolution_id' => $devolution->id,
                        'participation_id' => $participation->id,
                        'action' => 'vender'
                    ]);
                }
            }

            // Crear registros de pago múltiples si se proporcionaron (ignorar importes ~0)
            if (isset($data['liquidacion']['pagos']) && !empty($data['liquidacion']['pagos'])) {
                foreach ($data['liquidacion']['pagos'] as $pago) {
                    $rawAmount = (float) ($pago['amount'] ?? 0);
                    if (abs($rawAmount) <= 0.009) {
                        continue;
                    }
                    $signedAmount = ($tipoDevolucion === 'vendedor' && $refundToSeller > 0.009)
                        ? -abs($rawAmount)
                        : $rawAmount;
                    $paymentNote = ($tipoDevolucion === 'vendedor' && $refundToSeller > 0.009)
                        ? 'Reembolso al vendedor - ' . ucfirst($pago['payment_method'])
                        : 'Pago de liquidación - ' . ucfirst($pago['payment_method']);

                    DevolutionPayment::create([
                        'devolution_id' => $devolution->id,
                        'amount' => $signedAmount,
                        'payment_method' => $pago['payment_method'],
                        'from_number' => null,
                        'notes' => $paymentNote,
                        'payment_date' => $now
                    ]);
                }
            }

            // La deuda del vendedor solo descuenta los apuntes de seller_settlements: los pagos (o reembolsos de fianza) de su devolución también cuentan.
            $sellerSettlementFromDevolution = null;
            $devolutionPaid = round((float) collect($data['liquidacion']['pagos'] ?? [])->sum(fn ($p) => max(0, (float) ($p['amount'] ?? 0))), 2);
            if ($tipoDevolucion === 'vendedor' && $sellerIdForSell && $devolutionPaid > 0) {
                $isRefund = $refundToSeller > 0.009;
                $signedSettlementPaid = $isRefund ? -$devolutionPaid : $devolutionPaid;
                $settlementNote = $isRefund
                    ? 'Reembolso por devolución #'.$devolution->id
                    : 'Pago en devolución #'.$devolution->id;

                $settlementService = app(SellerSettlementRegistrationService::class);
                $resolvedStoreReserveId = ! empty($data['reserve_id']) ? (int) $data['reserve_id'] : ($devolution->resolvedReserveId() ?: null);
                $storeReserveIdsPool = $resolvedStoreReserveId ? $this->reserveIdsForInventoryPool($resolvedStoreReserveId) : null;
                $sellerParticipations = $settlementService->eligibleParticipations((int) $sellerIdForSell, (int) $data['lottery_id'], $storeReserveIdsPool);
                $sellerTotal = (float) $sellerParticipations->sum(fn ($p) => SellerSettlementRegistrationService::participationPrice($p));
                $previousPaid = $settlementService->previousPaid((int) $sellerIdForSell, (int) $data['lottery_id'], $storeReserveIdsPool);
                $sellerSettlementFromDevolution = SellerSettlement::create([
                    'seller_id' => $sellerIdForSell,
                    'lottery_id' => $data['lottery_id'],
                    'reserve_id' => $resolvedStoreReserveId,
                    'user_id' => $userId,
                    'total_amount' => $sellerTotal,
                    'paid_amount' => $signedSettlementPaid,
                    'pending_amount' => round($sellerTotal - $previousPaid - $signedSettlementPaid, 2),
                    'total_participations' => $sellerParticipations->count(),
                    'calculated_participations' => 0,
                    'settlement_date' => $now->format('Y-m-d'),
                    'settlement_time' => $now->format('H:i:s'),
                    'notes' => $settlementNote,
                ]);
                foreach ($data['liquidacion']['pagos'] as $pago) {
                    if ((float) ($pago['amount'] ?? 0) <= 0) {
                        continue;
                    }
                    $signedRowAmount = $isRefund ? -abs((float) $pago['amount']) : (float) $pago['amount'];
                    SellerSettlementPayment::create([
                        'seller_settlement_id' => $sellerSettlementFromDevolution->id,
                        'amount' => $signedRowAmount,
                        'payment_method' => $pago['payment_method'],
                        'notes' => $settlementNote,
                        'payment_date' => $now,
                    ]);
                }
            }

            if ($requiresPrizePaymentMode && ! empty($data['prize_payment_mode'])) {
                $onlinePayer = ($data['prize_payment_mode'] ?? '') === 'online'
                    ? EntityLotteryPrizeSetting::PAYER_PARTILOT
                    : null;

                app(EntityLotteryPrizePaymentService::class)->lockModeFromDevolution(
                    (int) $data['entity_id'],
                    (int) $data['lottery_id'],
                    (string) $data['prize_payment_mode'],
                    (int) $userId,
                    $onlinePayer,
                    is_array($data['presencial_contact'] ?? null) ? $data['presencial_contact'] : null
                );

                $entity = Entity::find($data['entity_id']);
                app(LegalAcceptanceService::class)->recordDefinitiveLiquidationConfirmation(
                    auth()->user(),
                    $request,
                    [
                        'entity_id' => (int) $data['entity_id'],
                        'lottery_id' => (int) $data['lottery_id'],
                        'devolution_id' => $devolution->id,
                        'gestor_responsable_id' => $userId,
                        'texto_confirmacion' => trim((string) $request->input('confirmacion_liquidacion_definitiva', '')),
                        'participaciones_devueltas' => $totalParticipations,
                        'importe_total' => $totalLiquidation,
                    ],
                    $entity?->administration_id ? (int) $entity->administration_id : null
                );
            }

            DB::commit();

            if ($sellerSettlementFromDevolution && ($sellerForNotice = Seller::find($sellerIdForSell))) {
                try {
                    app(SellerSettlementRegistrationService::class)->notifySeller(
                        $sellerForNotice,
                        $sellerSettlementFromDevolution,
                        auth()->user(),
                        Entity::find($data['entity_id']),
                        $request->boolean('send_offline_sign_to_app', false)
                    );
                } catch (\Throwable $e) {
                    Log::warning('Aviso al vendedor tras devolución #'.$devolution->id.': '.$e->getMessage());
                }
            }

            // Comunicación pendiente (según especificación):
            // "Transmisión de devolución a la administración" con email a gestor principal de:
            // - administración (panel)
            // - entidad
            try {
                $hasReturnedToAdministration = DevolutionDetail::query()
                    ->where('devolution_id', $devolution->id)
                    ->where('action', 'devolver')
                    ->exists();

                $hasReturnedToEntity = DevolutionDetail::query()
                    ->where('devolution_id', $devolution->id)
                    ->whereIn('action', ['devolver', 'devolver_vendedor'])
                    ->exists();

                $hasSellerPayment = $tipoDevolucion === 'vendedor'
                    && round((float) collect($data['liquidacion']['pagos'] ?? [])->sum(fn ($p) => max(0, (float) ($p['amount'] ?? 0))), 2) > 0;

                // Aviso al gestor de entidad también en liquidaciones vendedor sin devoluciones (solo pago).
                $notifyEntityManager = $hasReturnedToEntity || $hasSellerPayment;

                if ($hasReturnedToAdministration || $notifyEntityManager) {
                    $devolution->loadMissing(['entity.administration', 'entity.manager.user', 'lottery']);

                    $entityManagerUser = $devolution->entity?->manager?->user;
                    $admin = $devolution->entity?->administration;

                    $adminManagerUser = null;
                    if ($admin) {
                        $adminManagerUser = \App\Models\Manager::query()
                            ->where('administration_id', $admin->id)
                            ->where('is_primary', true)
                            ->with('user')
                            ->first()?->user;
                    }

                    $communicationEmailService = app(CommunicationEmailService::class);

                    if ($hasReturnedToAdministration && $adminManagerUser && ! empty($adminManagerUser->email)) {
                        $communicationEmailService->sendAndLog(
                            recipientEmail: (string) $adminManagerUser->email,
                            recipientRole: 'gestor_administracion',
                            recipientUser: $adminManagerUser,
                            messageType: 'devolution_return_to_administration',
                            templateKey: null,
                            mailClass: DevolutionReturnedToAdministrationMail::class,
                            mailPayload: ['devolution_id' => $devolution->id],
                            context: ['devolution_id' => $devolution->id, 'entity_id' => $devolution->entity_id],
                        );
                    }

                    if ($notifyEntityManager && $entityManagerUser && ! empty($entityManagerUser->email)) {
                        $communicationEmailService->sendAndLog(
                            recipientEmail: (string) $entityManagerUser->email,
                            recipientRole: 'gestor_entidad',
                            recipientUser: $entityManagerUser,
                            messageType: 'devolution_return_to_entity',
                            templateKey: null,
                            mailClass: DevolutionReturnedToEntityManagerMail::class,
                            mailPayload: ['devolution_id' => $devolution->id],
                            context: ['devolution_id' => $devolution->id, 'entity_id' => $devolution->entity_id],
                        );
                    }
                }
            } catch (\Throwable $e) {
                // No bloquear la devolución si fallan los emails
                Log::warning('Fallo enviando emails devolución: ' . $e->getMessage());
            }

            $this->notifyDevolutionReturnedBulk(
                (int) $devolution->entity_id,
                (int) $devolution->id,
                (string) ($tipoDevolucion ?? 'administracion'),
                $request->boolean('send_offline_sign_to_app', false)
            );

            return response()->json([
                'success' => true,
                'message' => 'Devolución procesada correctamente',
                'devolution_id' => $devolution->id
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar la devolución: ' . $e->getMessage()
            ], 500);
        } finally {
            if ($storeLock) {
                optional($storeLock)->release();
            }
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $devolution = Devolution::with([
            'entity',
            'lottery',
            'reserve',
            'seller',
            'user',
            'details.participation.set',
            'payments',
        ])
            ->forUser(auth()->user())
            ->findOrFail($id);

        if (! $this->currentUser()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
            return redirect()->route('dashboard')->with(
                'error',
                'No puede ver este registro.'
            );
        }

        $reserveIdForPdf = $devolution->resolvedReserveId();
        $showCumulativeReservePdf = $devolution->isLatestForReservePdf();

        return view('devolutions.show', compact('devolution', 'reserveIdForPdf', 'showCumulativeReservePdf'));
    }

    /**
     * PDF individual de esta devolución/anulación.
     */
    public function downloadPdf(string $id)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $devolution = Devolution::query()
            ->forUser(auth()->user())
            ->findOrFail($id);

        if (! $this->currentUser()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
            return redirect()->route('dashboard')->with(
                'error',
                'No puede ver este registro.'
            );
        }

        $jobId = 'devpdf'.$devolution->id.'x'.bin2hex(random_bytes(6));
        Cache::put(GenerateDevolutionPdfJob::cacheKey($jobId), [
            'status' => 'processing',
            'devolution_id' => (int) $devolution->id,
            'user_id' => (int) auth()->id(),
        ], now()->addHours(6));

        GenerateDevolutionPdfJob::dispatch((int) $devolution->id, $jobId)->onQueue('pdf');

        return response()->view('devolutions.pdf_generating', [
            'checkUrl' => route('devolutions.pdf-status', ['jobId' => $jobId]),
        ]);
    }

    public function pdfJobStatus(string $jobId): JsonResponse
    {
        $payload = $this->pdfJobPayloadOrFail($jobId);
        if ($payload instanceof JsonResponse) {
            return $payload;
        }

        $body = [
            'status' => $payload['status'] ?? 'processing',
            'message' => $payload['message'] ?? null,
        ];
        if (($payload['status'] ?? '') === 'completed') {
            $body['download_url'] = route('devolutions.pdf-file', ['jobId' => $jobId]);
        }

        return response()->json($body);
    }

    public function pdfJobFile(string $jobId)
    {
        $payload = $this->pdfJobPayloadOrFail($jobId);
        if ($payload instanceof JsonResponse) {
            return $payload;
        }
        if (($payload['status'] ?? '') !== 'completed') {
            return response()->json(['success' => false, 'message' => 'El PDF todavía se está generando.'], 409);
        }

        $path = storage_path('app/generated_pdfs/'.$jobId.'.pdf');
        if (! is_file($path)) {
            return response()->json(['success' => false, 'message' => 'El PDF no está disponible.'], 404);
        }

        $name = (string) ($payload['filename'] ?? ('devolucion-'.$payload['devolution_id'].'.pdf'));

        return response()->download($path, $name, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    private function pdfJobPayloadOrFail(string $jobId): array|JsonResponse
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return response()->json(['success' => false, 'message' => 'Sesión no válida.'], 401);
        }
        if (! preg_match('/^devpdf\d+x[a-f0-9]{12}$/', $jobId)) {
            return response()->json(['success' => false, 'message' => 'PDF no encontrado.'], 404);
        }

        $payload = Cache::get(GenerateDevolutionPdfJob::cacheKey($jobId));
        if (! is_array($payload) || empty($payload['devolution_id'])) {
            return response()->json(['success' => false, 'message' => 'PDF no encontrado.'], 404);
        }

        $devolution = Devolution::query()->find((int) $payload['devolution_id']);
        if (! $devolution || ! $this->currentUser()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
            return response()->json(['success' => false, 'message' => 'Sin permiso.'], 403);
        }

        return $payload;
    }

    /**
     * PDF acumulativo de todas las devoluciones/anulaciones de la reserva de este movimiento.
     */
    public function downloadReservePdf(string $id, \App\Services\DevolutionReservePdfService $pdfService)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $devolution = Devolution::with(['details.participation.set'])
            ->forUser(auth()->user())
            ->findOrFail($id);

        if (! $this->currentUser()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
            return redirect()->route('dashboard')->with(
                'error',
                'No puede ver este registro.'
            );
        }

        $reserveId = $devolution->resolvedReserveId();
        if (! $reserveId) {
            return redirect()->route('devolutions.show', $id)->with(
                'error',
                'Este movimiento no está vinculado a una reserva; no se puede generar el PDF acumulativo.'
            );
        }

        try {
            $built = $pdfService->build((int) $reserveId);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('devolutions.show', $id)->with('error', $e->getMessage());
        }

        return response($built['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$built['filename'].'"',
        ]);
    }

    /**
     * reserve_id del request, del set, o el más frecuente entre las participaciones.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int>  $participationIds
     */
    private function resolveReserveIdForStore(array $data, array $participationIds = []): ?int
    {
        if (! empty($data['reserve_id'])) {
            return (int) $data['reserve_id'];
        }

        if (! empty($data['set_id'])) {
            $fromSet = Set::query()->where('id', (int) $data['set_id'])->value('reserve_id');

            return $fromSet ? (int) $fromSet : null;
        }

        if ($participationIds === []) {
            return null;
        }

        $setIds = Participation::query()
            ->whereIn('id', $participationIds)
            ->pluck('set_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($setIds === []) {
            return null;
        }

        $counts = Set::query()
            ->whereIn('id', $setIds)
            ->whereNotNull('reserve_id')
            ->pluck('reserve_id')
            ->countBy();

        if ($counts->isEmpty()) {
            return null;
        }

        return (int) $counts->sortDesc()->keys()->first();
    }

    /**
     * Reservas hermanas del mismo inventario (misma entidad + sorteo + números jugados).
     *
     * @return array<int>
     */
    private function siblingReserveIdsForDevolutionPool(int $reserveId): array
    {
        return Set::siblingReserveIdsForNumbering($reserveId);
    }

    /**
     * Sets del pool de inventario de una reserva (incluye reservas hermanas con los mismos números).
     * La ficha visual sigue siendo por reserva; el wizard opera sobre el pool compartido.
     *
     * @return array<int>
     */
    /**
     * @return array<int>
     */
    private function reserveIdsForInventoryPool(int $reserveId): array
    {
        return $this->siblingReserveIdsForDevolutionPool($reserveId);
    }

    private function setIdsForReserveInventoryPool(int $reserveId, bool $activeOnly = true): array
    {
        $siblingIds = $this->siblingReserveIdsForDevolutionPool($reserveId);
        $query = Set::forUser(auth()->user())->whereIn('reserve_id', $siblingIds);
        if ($activeOnly) {
            $query->where('status', 1);
        }

        return $query->orderBy('set_number')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        return redirect()->route('devolutions.show', $id)
            ->with('error', 'Las devoluciones no se pueden editar una vez registradas.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        abort(403, 'Las devoluciones no se pueden editar una vez registradas.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $tipoReq = $request->input('tipo_devolucion', 'administracion');
        if ($tipoReq !== 'vendedor' && ! $this->currentUser()->isSuperAdmin() && ! $this->currentUser()->isAdministration()) {
            $pagosReq = collect($request->input('liquidacion.pagos', []))
                ->filter(fn ($p) => abs((float) ($p['amount'] ?? 0)) > 0.009);
            if ($pagosReq->isNotEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'La entidad no puede registrar apuntes económicos de entidad a administración.',
                ], 403);
            }
        }

        $forceSync = $request->boolean('force_sync', false);
        if (! $forceSync) {
            $devolution = Devolution::with('details')
                ->forUser(auth()->user())
                ->findOrFail($id);

            if (! $this->currentUser()->canManageEntityDevolutions((int) $devolution->entity_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permiso para eliminar esta devolución.',
                ], 403);
            }

            $task = app(BackgroundTaskService::class)->createTask(auth()->user(), [
                'type' => BackgroundTask::TYPE_DEVOLUTION_DELETE,
                'payload' => [
                    'devolution_id' => (int) $id,
                    'entity_id' => (int) $devolution->entity_id,
                ],
                'entity_id' => (int) $devolution->entity_id,
                'resource_key' => 'devolution_delete:'.$id,
            ]);

            if ($task->status === BackgroundTask::STATUS_PENDING) {
                ProcessDevolutionDeleteTask::dispatch($task->uuid);
            }

            return response()->json([
                'success' => true,
                'queued' => true,
                'message' => 'Eliminación enviada a segundo plano.',
                'task_uuid' => $task->uuid,
                'poll_url' => route('background-tasks.show', ['uuid' => $task->uuid]),
            ]);
        }

        try {
            DB::beginTransaction();

            $devolution = Devolution::with('details')
                ->forUser(auth()->user())
                ->findOrFail($id);

            if (! $this->currentUser()->canManageEntityDevolutions((int) $devolution->entity_id)) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permiso para eliminar esta devolución.',
                ], 403);
            }

            // Revertir cada participación según el tipo de acción y devolution.seller_id (sin nuevos campos)
            // Si la devolución tiene seller_id → participaciones asignadas a ese vendedor (asignada); si no → disponible
            $sellerId = $devolution->seller_id;

            foreach ($devolution->details as $detail) {
                $participation = Participation::forUser(auth()->user())->find($detail->participation_id);
                if (!$participation) {
                    continue;
                }

                $updateData = [
                    'return_date' => null,
                    'return_time' => null,
                    'return_reason' => null,
                    'returned_by' => null,
                ];

                if ($detail->action === 'devolver_vendedor') {
                    // Restaurar: estaba asignada al vendedor de la devolución
                    $updateData['status'] = $sellerId ? 'asignada' : 'disponible';
                    $updateData['seller_id'] = $sellerId;
                } elseif ($detail->action === 'devolver') {
                    // Entidad→administración: quedan disponibles sin vendedor
                    $updateData['status'] = 'disponible';
                    $updateData['seller_id'] = null;
                } else {
                    // action === 'vender': deshacer liquidación; si la devolución es de vendedor, quedan asignadas a él
                    $updateData['status'] = $sellerId ? 'asignada' : 'disponible';
                    $updateData['seller_id'] = $sellerId;
                    $updateData['sale_date'] = null;
                    $updateData['sale_time'] = null;
                    $updateData['sale_amount'] = null;
                    $updateData['notes'] = null;
                    // No tocar buyer_name, buyer_phone, buyer_email, buyer_nif (pueden estar digitalizados)
                }

                $participation->update($updateData);
            }

            // Eliminar detalles de devolución
            $devolution->details()->delete();

            if ($sellerId) {
                $linkedSettlementIds = SellerSettlement::where('seller_id', $sellerId)
                    ->where('notes', 'Pago en devolución #'.$devolution->id)
                    ->pluck('id');
                SellerSettlementPayment::whereIn('seller_settlement_id', $linkedSettlementIds)->delete();
                SellerSettlement::whereIn('id', $linkedSettlementIds)->delete();
            }

            // Eliminar la devolución
            $devolution->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Devolución eliminada correctamente'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar la devolución: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * API: Listado de devoluciones (JSON)
     */
    public function apiIndex()
    {
        return $this->data();
    }

    /**
     * API: Crear devolución (delega en store; store ya devuelve JSON)
     */
    public function apiStore(Request $request)
    {
        return $this->store($request);
    }

    /**
     * API: Ver una devolución (JSON)
     */
    public function apiShow(string $id)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $devolution = Devolution::with([
            'entity',
            'lottery',
            'seller',
            'user',
            'details.participation.set',
            'payments',
        ])
            ->forUser(auth()->user())
            ->findOrFail($id);

        if (! $this->currentUser()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
            return response()->json(['success' => false, 'message' => 'Sin permiso para esta devolución.'], 403);
        }

        return response()->json([
            'success' => true,
            'devolution' => $devolution,
        ]);
    }

    /**
     * API: Actualizar devolución (JSON)
     */
    public function apiUpdate(Request $request, string $id)
    {
        $this->update($request, $id);
        return response()->json(['success' => true, 'message' => 'Actualizado']);
    }

    /**
     * API: Eliminar devolución (delega en destroy; destroy ya devuelve JSON)
     */
    public function apiDestroy(Request $request, string $id)
    {
        return $this->destroy($request, $id);
    }

    /**
     * Obtener datos para la tabla de devoluciones (DataTable)
     */
    public function data()
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $query = Devolution::with(['entity', 'lottery', 'seller', 'user', 'details', 'payments'])
            ->forUser(auth()->user());
        $this->scopeDevolutionsToManagedEntities($query);

        $devolutions = $query
            ->select([
                'devolutions.id',
                'devolutions.entity_id',
                'devolutions.lottery_id',
                'devolutions.seller_id',
                'devolutions.user_id',
                'devolutions.total_participations',
                'devolutions.total_liquidation',
                'devolutions.return_reason',
                'devolutions.devolution_date',
                'devolutions.devolution_time',
                'devolutions.status',
                'devolutions.notes',
                'devolutions.created_at',
                'devolutions.updated_at',
            ])
            ->orderBy('devolutions.created_at', 'desc')
            ->get()
            ->map(function ($devolution) {
                // Contar participaciones devueltas vs vendidas
                $returnedCount = $devolution->details()->where('action', 'devolver')->count();
                $soldCount = $devolution->details()->where('action', 'vender')->count();
                
                // Total liquidación: usar valor guardado si existe, si no calcular desde detalles
                $totalLiquidation = $devolution->total_liquidation !== null
                    ? (float) $devolution->total_liquidation
                    : 0;
                if ($totalLiquidation == 0 && $soldCount > 0) {
                    $soldParticipations = $devolution->details()->where('action', 'vender')->with('participation.set')->get();
                    $tipoForPrice = $devolution->seller_id ? 'vendedor' : 'administracion';
                    foreach ($soldParticipations as $detail) {
                        if ($detail->participation && $detail->participation->set) {
                            $totalLiquidation += self::liquidationUnitPrice($detail->participation->set, $tipoForPrice);
                        }
                    }
                }
                $totalPayments = 0;
                
                // Calcular pagos registrados (suma de amount en pagos de la devolución)
                $totalPayments = $devolution->payments()->sum('amount') ?? 0;

                return [
                    'id' => $devolution->id,
                    'entity_name' => $devolution->entity->name ?? 'N/A',
                    'lottery_name' => $devolution->lottery->name ?? 'N/A',
                    'total_participations' => $devolution->total_participations,
                    'returned_participations' => $returnedCount,
                    'return_date' => $devolution->devolution_date ? Carbon::parse($devolution->devolution_date)->format('d/m/Y') : '-',
                    'total_liquidation' => number_format($totalLiquidation, 2),
                    'total_payments' => number_format($totalPayments, 2),
                    'user_name' => $devolution->user->name ?? 'N/A',
                    'actions' => $this->generateActions($devolution->id)
                ];
            });

        return response()->json([
            'data' => $devolutions
        ]);
    }

    /**
     * Obtener entidades disponibles.
     * Si el usuario es gestor (tiene registros en managers), solo devuelve entidades donde es gestor.
     * Así en devoluciones solo puede devolver participaciones de sus entidades gestionadas.
     */
    public function getEntities()
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $user = $this->currentUser();
        // Superadmin y administración ven todas sus entidades accesibles; el resto prioriza managers (gestor).
        if ($user->isSuperAdmin() || $user->isAdministration()) {
            $entityIds = $user->accessibleEntityIds();
        } else {
            $entityIds = $user->getManagerEntityIds();
            if (empty($entityIds)) {
                $entityIds = $user->accessibleEntityIds();
            }
        }
        $entityIds = array_values(array_filter(
            $entityIds,
            fn ($id) => $user->canViewDevolutionForEntity((int) $id)
        ));
        if (empty($entityIds)) {
            return response()->json(['success' => true, 'entities' => []]);
        }

        $query = Entity::with('administration')->whereIn('id', $entityIds);
        // En la app (API) solo se devuelven entidades activas; en la web se devuelven todas para mostrarlas y bloquear las inactivas
        if (request()->is('api/*')) {
            $query->where('status', 1);
        }
        $entities = $query->get()
            ->map(function ($entity) {
                return [
                    'id' => $entity->id,
                    'name' => $entity->name,
                    'image' => $entity->image,
                    'province' => $entity->province ?? 'N/A',
                    'city' => $entity->city ?? 'N/A',
                    'administration_name' => $entity->administration->name ?? 'Sin administración',
                    'status' => $entity->status == 1 ? 'activo' : ($entity->status == 0 ? 'inactivo' : 'pendiente'),
                ];
            });

        return response()->json([
            'success' => true,
            'entities' => $entities,
        ]);
    }

    /**
     * Obtener sorteos de una entidad
     */
    public function getLotteriesByEntity(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $entityId = $request->get('entity_id');
        if (! $this->currentUser()->canAccessEntity((int) $entityId)
            || ! $this->currentUser()->canViewDevolutionForEntity((int) $entityId)) {
            return response()->json([
                'success' => true,
                'lotteries' => collect(),
            ]);
        }

        $lotteries = Lottery::select(['lotteries.id', 'lotteries.name', 'lotteries.description', 'lotteries.draw_date', 'lotteries.image'])
            ->join('reserves', 'lotteries.id', '=', 'reserves.lottery_id')
            ->where('reserves.entity_id', $entityId)
            ->distinct()
            ->get();

        return response()->json([
            'success' => true,
            'lotteries' => $lotteries
        ]);
    }

    /**
     * Obtener vendedores de una entidad
     */
    public function getSellersByEntity(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $entityId = $request->get('entity_id');
        if (! $this->currentUser()->canAccessEntity((int) $entityId)
            || ! $this->currentUser()->canViewDevolutionForEntity((int) $entityId)) {
            return response()->json([
                'success' => true,
                'sellers' => collect(),
            ]);
        }
        
        // Ahora usamos la relación many-to-many. Mostrar Activo, Pendiente y Bloqueado (solo ocultar Inactivo)
        $sellers = Seller::with(['user:id,name,last_name,email,phone,image'])
            ->forUser(auth()->user())
            ->whereHas('entities', function($query) use ($entityId) {
                $query->where('entities.id', $entityId);
            })
            ->whereIn('status', [\App\Models\Seller::STATUS_ACTIVE/*, \App\Models\Seller::STATUS_PENDING, \App\Models\Seller::STATUS_BLOCKED*/])
            ->get()
            ->map(function($seller) {
                $statusMap = [
                    \App\Models\Seller::STATUS_ACTIVE => 'active',
                    \App\Models\Seller::STATUS_PENDING => 'pending',
                    \App\Models\Seller::STATUS_BLOCKED => 'blocked',
                ];
                $status = $statusMap[(int) $seller->status] ?? 'inactive';
                return [
                    'id' => $seller->id,
                    'user_id' => $seller->user_id,
                    'seller_type' => $seller->seller_type,
                    'status' => $status,
                    'user' => [
                        'id' => $seller->user ? $seller->user->id : null,
                        'name' => $seller->display_name,
                        'last_name' => $seller->display_last_name,
                        'email' => $seller->display_email,
                        'phone' => $seller->display_phone,
                        'image' => $seller->user ? $seller->user->image : null,
                    ],
                    'image' => $seller->user ? $seller->user->image : null,
                ];
            });

        return response()->json([
            'success' => true,
            'sellers' => $sellers
        ]);
    }

    /**
     * Obtener sets por vendedor y sorteo (legacy - para devoluciones de vendedores)
     */
    public function getSetsBySellerAndLottery(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $sellerId = $request->get('seller_id');
        $lotteryId = $request->get('lottery_id');

        if (! $this->currentUser()->canAccessSeller((int) $sellerId)) {
            return response()->json([]);
        }

        $sets = Set::with(['reserve'])
            ->forUser(auth()->user())
            ->whereHas('reserve', function($query) use ($lotteryId) {
                $query->where('lottery_id', $lotteryId);
            })
            ->whereHas('participations', function($query) use ($sellerId) {
                $query->where('seller_id', $sellerId)
                      ->where('status', 'asignada');
            })
            ->select([
                'sets.id',
                'sets.set_name',
                'sets.set_number',
                'sets.reserve_id'
            ])
            ->orderBy('sets.set_number')
            ->get();

        return response()->json($sets);
    }

    /**
     * Obtener sets por entidad y sorteo (para devoluciones de entidad)
     * Solo muestra sets que tienen participaciones sin devolver
     */
    public function getSetsByEntityAndLottery(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $entityId = $request->get('entity_id');
        $lotteryId = $request->get('lottery_id');

        if (! $this->currentUser()->canAccessEntity((int) $entityId)
            || ! $this->currentUser()->canViewDevolutionForEntity((int) $entityId)) {
            return response()->json([
                'success' => true,
                'sets' => collect(),
            ]);
        }

        $needsAdminClosure = ! EntityLotteryPrizeSetting::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->whereNotNull('mode_locked_at')
            ->exists();

        // Solo sets FÍSICOS (asignación: no se asignan sets digitales; los digitales se venden en pool por entidad)
        $sets = Set::with(['reserve.lottery:id,name'])
            ->forUser(auth()->user())
            ->where('entity_id', $entityId)
            ->where('sets.physical_participations', '>', 0)
            ->whereHas('reserve', function($query) use ($lotteryId) {
                $query->where('lottery_id', $lotteryId);
            })
            ->whereHas('participations', function($query) use ($needsAdminClosure) {
                $statuses = $needsAdminClosure
                    ? ['disponible', 'asignada', 'vendida']
                    : ['disponible', 'asignada'];
                $query->whereIn('status', $statuses)
                      ->where('status', '!=', 'anulada');
            })
            ->select([
                'sets.id',
                'sets.set_name',
                'sets.set_number',
                'sets.reserve_id',
                'sets.digital_participations',
                'sets.physical_participations'
            ])
            ->orderBy('sets.set_number')
            ->get();

        return response()->json([
            'success' => true,
            'sets' => $sets
        ]);
    }

    /**
     * Obtener reservas por entidad y sorteo (para asignación/devolución por reserva).
     * Si solo hay una reserva, el front puede preseleccionarla.
     * Opcional: seller_id para devolución vendedor→entidad (solo reservas con participaciones de ese vendedor).
     */
    public function getReservesByEntityAndLottery(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $entityId = $request->get('entity_id');
        $lotteryId = $request->get('lottery_id');
        $sellerId = $request->get('seller_id');

        if (! $entityId || ! $lotteryId) {
            return response()->json(['success' => true, 'reserves' => []]);
        }

        if (! $this->currentUser()->canAccessEntity((int) $entityId)
            || ! $this->currentUser()->canViewDevolutionForEntity((int) $entityId)) {
            return response()->json(['success' => true, 'reserves' => []]);
        }

        if ($sellerId && !$this->currentUser()->canAccessSeller((int) $sellerId)) {
            return response()->json(['success' => true, 'reserves' => []]);
        }

        $reservesQuery = Reserve::forUser(auth()->user())
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->whereHas('sets', function ($q) use ($sellerId) {
                $q->whereHas('participations', function ($p) use ($sellerId) {
                    // Vendidas también: si ya no queda papel, la liquidación sigue necesitando la reserva.
                    $p->whereIn('status', ['disponible', 'asignada', 'vendida', 'pagada'])
                      ->where('status', '!=', 'anulada');
                    if ($sellerId) {
                        $p->where('seller_id', $sellerId);
                    }
                });
            })
            ->orderBy('id');

        // Agrupar por números jugados: mismas cifras = un solo inventario en el wizard
        $grouped = [];
        foreach ($reservesQuery->get() as $reserve) {
            $nums = $reserve->reservation_numbers;
            $key = Set::normalizeReservationNumbersKey(is_array($nums) ? $nums : []);
            if ($key === '') {
                $key = 'id:'.$reserve->id;
            }
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'anchor' => $reserve,
                    'ids' => [],
                    'numbers' => is_array($nums) ? $nums : [],
                ];
            }
            $grouped[$key]['ids'][] = (int) $reserve->id;
            // Ancla = reserva más antigua del pool (la que ya usa el backend para expandir hermanas)
            if ((int) $reserve->id < (int) $grouped[$key]['anchor']->id) {
                $grouped[$key]['anchor'] = $reserve;
            }
        }

        $reserves = collect($grouped)->map(function (array $group) {
            $anchor = $group['anchor'];
            $ids = array_values(array_unique($group['ids']));
            sort($ids);
            $poolCount = count($ids);
            $nums = $group['numbers'];

            if (is_array($nums) && count($nums) > 0) {
                $numbersLabel = 'Números '.implode(' · ', $nums);
            } else {
                $numbersLabel = 'Reserva #'.str_pad((string) $anchor->id, 5, '0', STR_PAD_LEFT);
            }

            if ($poolCount > 1) {
                $label = $numbersLabel.' · inventario unificado ('.$poolCount.' reservas)';
            } else {
                $label = $numbersLabel;
            }

            $poolSetIds = Set::query()->whereIn('reserve_id', $ids)->pluck('id')->all();
            $poolDisponibles = empty($poolSetIds) ? 0 : Participation::query()
                ->whereIn('set_id', $poolSetIds)
                ->whereIn('status', ['disponible', 'asignada'])
                ->count();
            $poolVendidas = empty($poolSetIds) ? 0 : Participation::query()
                ->whereIn('set_id', $poolSetIds)
                ->sold()
                ->count();
            $allSold = $poolDisponibles === 0 && $poolVendidas > 0;

            return [
                'id' => (int) $anchor->id,
                'reservation_numbers' => $nums,
                'display_label' => $allSold ? $label.' · Todo vendido (Devolución 0)' : $label,
                'pool_count' => $poolCount,
                'sibling_ids' => $ids,
                'all_sold' => $allSold,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'reserves' => $reserves,
        ]);
    }

    /**
     * Marcar todas las participaciones disponibles de una reserva/pool como vendidas
     * tras confirmación explícita con la palabra "vender".
     */
    public function sellAvailableForReserve(Request $request): JsonResponse
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $validated = $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'lottery_id' => ['required', 'integer', 'exists:lotteries,id'],
            'reserve_id' => ['required', 'integer', 'exists:reserves,id'],
            'seller_id' => ['nullable', 'integer', 'exists:sellers,id'],
            'tipo_devolucion' => ['nullable', 'string', 'in:vendedor,administracion'],
            'confirm_word' => ['required', 'string'],
        ]);

        if (mb_strtolower(trim($validated['confirm_word'])) !== 'vender') {
            return response()->json([
                'success' => false,
                'message' => 'Debe escribir exactamente la palabra "vender" para confirmar.',
            ], 422);
        }

        $entityId = (int) $validated['entity_id'];
        $lotteryId = (int) $validated['lottery_id'];
        $reserveId = (int) $validated['reserve_id'];

        $user = $this->currentUser();
        if (! $user->canAccessEntity($entityId) || ! $user->canManageEntityDevolutions($entityId)) {
            return response()->json([
                'success' => false,
                'message' => 'Sin permisos para operar sobre esta entidad.',
            ], 403);
        }

        $reserve = Reserve::forUser($user)
            ->where('id', $reserveId)
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->first();

        if (! $reserve) {
            return response()->json([
                'success' => false,
                'message' => 'No se encontró la reserva para esa entidad y sorteo.',
            ], 404);
        }

        $poolSetIds = $this->setIdsForReserveInventoryPool($reserveId, false);
        if (empty($poolSetIds)) {
            return response()->json([
                'success' => false,
                'message' => 'No hay sets asociados a la reserva.',
            ], 422);
        }

        $sellerId = ! empty($validated['seller_id']) ? (int) $validated['seller_id'] : null;
        if ($sellerId && ! $user->canAccessSeller($sellerId)) {
            return response()->json([
                'success' => false,
                'message' => 'Sin permisos para operar sobre este vendedor.',
            ], 403);
        }

        $resultCounts = DB::transaction(function () use ($poolSetIds, $sellerId) {
            $now = now();

            if ($sellerId) {
                $soldPhysical = Participation::query()
                    ->whereIn('set_id', $poolSetIds)
                    ->where('seller_id', $sellerId)
                    ->whereIn('status', ['disponible', 'asignada'])
                    ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                    ->update([
                        'status' => 'vendida',
                        'sale_date' => $now->toDateString(),
                        'sale_time' => $now->format('H:i:s'),
                        'updated_at' => $now,
                    ]);

                return [
                    'sold_physical' => $soldPhysical,
                    'returned_digital' => 0,
                ];
            }

            $soldPhysical = Participation::query()
                ->whereIn('set_id', $poolSetIds)
                ->whereNotIn('status', ['vendida', 'pagada', 'devuelta', 'anulada'])
                ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                ->update([
                    'status' => 'vendida',
                    'sale_date' => $now->toDateString(),
                    'sale_time' => $now->format('H:i:s'),
                    'updated_at' => $now,
                ]);

            $returnedDigital = Participation::query()
                ->whereIn('set_id', $poolSetIds)
                ->whereNotIn('status', ['vendida', 'pagada', 'devuelta', 'anulada'])
                ->whereRaw("participation_code LIKE '1D/%'")
                ->update([
                    'status' => 'devuelta',
                    'updated_at' => $now,
                ]);

            return [
                'sold_physical' => $soldPhysical,
                'returned_digital' => $returnedDigital,
            ];
        });

        $partsMsg = [];
        if ($resultCounts['sold_physical'] > 0) {
            $partsMsg[] = "{$resultCounts['sold_physical']} física(s) marcada(s) como vendida(s)";
        }
        if ($resultCounts['returned_digital'] > 0) {
            $partsMsg[] = "{$resultCounts['returned_digital']} digital(es) pasada(s) a devuelta(s)";
        }

        return response()->json([
            'success' => true,
            'sold_count' => $resultCounts['sold_physical'],
            'returned_digital_count' => $resultCounts['returned_digital'],
            'message' => ! empty($partsMsg)
                ? implode(' y ', $partsMsg).'.'
                : 'No había participaciones disponibles para procesar.',
        ]);
    }

    /**
     * Obtener apuntes económicos de un bloque Entidad + Sorteo + Reserva (solo Super Admin y Administración).
     */
    public function getEconomicEntries(Request $request): JsonResponse
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $user = $this->currentUser();
        if (! $user->isSuperAdmin() && ! $user->isAdministration()) {
            return response()->json(['success' => false, 'message' => 'Solo Administración o Super Administrador pueden gestionar apuntes económicos.'], 403);
        }

        $validated = $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'lottery_id' => ['required', 'integer', 'exists:lotteries,id'],
            'reserve_id' => ['required', 'integer', 'exists:reserves,id'],
        ]);

        $entityId = (int) $validated['entity_id'];
        $lotteryId = (int) $validated['lottery_id'];
        $reserveId = (int) $validated['reserve_id'];

        if (! $user->canAccessEntity($entityId)) {
            return response()->json(['success' => false, 'message' => 'Sin acceso a esta entidad.'], 403);
        }

        $rows = $this->buildConsolidatedDevolutionRows($user, $entityId);
        $row = collect($rows)->first(fn ($r) => (int) $r['lottery_id'] === $lotteryId && (int) $r['anchor_reserve_id'] === $reserveId);

        $poolIds = $this->setIdsForReserveInventoryPool($reserveId, false);
        $reserveIds = ! empty($poolIds)
            ? Set::query()->whereIn('id', $poolIds)->pluck('reserve_id')->unique()->values()->all()
            : [$reserveId];

        $devolutions = Devolution::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->whereNull('seller_id')
            ->where(function ($q) use ($reserveIds) {
                $q->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
            })
            ->with('payments')
            ->orderByDesc('id')
            ->get();

        $entries = [];
        /** @var Devolution $dev */
        foreach ($devolutions as $dev) {
            foreach ($dev->payments as $p) {
                $amount = (float) $p->amount;
                $entries[] = [
                    'id' => $p->id,
                    'devolution_id' => $dev->id,
                    'date' => $p->payment_date ? $p->payment_date->format('d/m/Y H:i') : ($p->created_at?->format('d/m/Y H:i') ?? '—'),
                    'type' => $amount < 0 ? 'surplus_refund' : 'payment',
                    'type_label' => $amount < 0 ? 'Devolución superávit' : 'Pago entidad',
                    'method' => ucfirst((string) $p->payment_method),
                    'amount' => $amount,
                    'notes' => $p->notes ?? '',
                    'pdf_url' => route('devolutions.economic-entry-pdf', $p->id),
                    'can_delete' => true,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'summary' => $row,
            'entries' => $entries,
        ]);
    }

    /**
     * Registrar apunte económico (pago de deuda o devolución de superávit) desde la tabla consolidada.
     */
    public function storeEconomicEntry(Request $request): JsonResponse
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $user = $this->currentUser();
        if (! $user->isSuperAdmin() && ! $user->isAdministration()) {
            return response()->json(['success' => false, 'message' => 'Solo Administración o Super Administrador pueden registrar apuntes económicos.'], 403);
        }

        $validated = $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'lottery_id' => ['required', 'integer', 'exists:lotteries,id'],
            'reserve_id' => ['required', 'integer', 'exists:reserves,id'],
            'entry_type' => ['required', 'in:payment,surplus_refund'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'in:efectivo,bizum,transferencia,otro'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $entityId = (int) $validated['entity_id'];
        $lotteryId = (int) $validated['lottery_id'];
        $reserveId = (int) $validated['reserve_id'];

        if (! $user->canAccessEntity($entityId)) {
            return response()->json(['success' => false, 'message' => 'Sin acceso a esta entidad.'], 403);
        }

        $signedAmount = $validated['entry_type'] === 'surplus_refund'
            ? -abs((float) $validated['amount'])
            : abs((float) $validated['amount']);
        $paymentMethod = (string) $validated['payment_method'];

        $lockKey = sprintf(
            'economic-entry:%d:%d:%d:%.2f:%s',
            $entityId,
            $lotteryId,
            $reserveId,
            $signedAmount,
            $paymentMethod
        );
        $lock = Cache::lock($lockKey, 30);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Ya se está registrando un apunte igual. Espera un momento y no pulses otra vez.',
            ], 409);
        }

        try {
            $duplicate = $this->findRecentDuplicateEconomicPayment(
                $entityId,
                $lotteryId,
                $reserveId,
                $signedAmount,
                $paymentMethod
            );
            if ($duplicate) {
                return response()->json([
                    'success' => true,
                    'message' => 'Apunte ya registrado (se evitó un duplicado por doble clic).',
                    'payment' => $duplicate,
                    'deduplicated' => true,
                ]);
            }

            $payment = DB::transaction(function () use ($entityId, $lotteryId, $reserveId, $user, $validated, $signedAmount, $paymentMethod) {
                $devolution = Devolution::query()
                    ->where('entity_id', $entityId)
                    ->where('lottery_id', $lotteryId)
                    ->where('reserve_id', $reserveId)
                    ->whereNull('seller_id')
                    ->orderByDesc('id')
                    ->first();

                if (! $devolution) {
                    $now = now();
                    $devolution = Devolution::create([
                        'entity_id' => $entityId,
                        'lottery_id' => $lotteryId,
                        'reserve_id' => $reserveId,
                        'seller_id' => null,
                        'user_id' => $user->id,
                        'total_participations' => 0,
                        'total_liquidation' => 0,
                        'return_reason' => 'Apunte económico',
                        'devolution_date' => $now->toDateString(),
                        'devolution_time' => $now->format('H:i:s'),
                        'status' => 'liquidado',
                        'notes' => 'Cabecera creada automáticamente para apuntes económicos.',
                    ]);
                }

                $defaultNote = $validated['entry_type'] === 'surplus_refund'
                    ? 'Devolución de superávit (Administración → Entidad) - '.ucfirst($paymentMethod)
                    : 'Pago recibido (Entidad → Administración) - '.ucfirst($paymentMethod);

                return DevolutionPayment::create([
                    'devolution_id' => $devolution->id,
                    'amount' => $signedAmount,
                    'payment_method' => $paymentMethod,
                    'from_number' => null,
                    'notes' => trim((string) ($validated['notes'] ?? '')) ?: $defaultNote,
                    'payment_date' => now(),
                ]);
            });
        } finally {
            optional($lock)->release();
        }

        return response()->json([
            'success' => true,
            'message' => 'Apunte económico registrado correctamente.',
            'payment' => $payment,
        ]);
    }

    /**
     * Foto finish individual de todos los vendedores de una entidad/sorteo/reserva.
     */
    public function entitySellersBreakdown(Request $request): JsonResponse
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $entityId = (int) $request->query('entity_id');
        $lotteryId = (int) $request->query('lottery_id');
        $reserveId = (int) $request->query('reserve_id');
        $user = $this->currentUser();

        if (! $entityId || ! $lotteryId) {
            return response()->json(['success' => false, 'message' => 'Faltan parámetros de entidad o sorteo.'], 422);
        }

        if (! $user->canAccessEntity($entityId) || ! $user->canViewDevolutionForEntity($entityId)) {
            return response()->json(['success' => false, 'message' => 'Sin acceso a esta entidad.'], 403);
        }

        $sellers = Seller::query()
            ->whereHas('entities', fn ($q) => $q->where('entities.id', $entityId))
            ->with('user:id,name,last_name,last_name2')
            ->get();

        if ($sellers->isEmpty()) {
            return response()->json(['success' => true, 'sellers' => []]);
        }

        $setQuery = Set::query()->where('entity_id', $entityId);
        if ($reserveId > 0) {
            $setQuery->where('reserve_id', $reserveId);
        } else {
            $setQuery->whereHas('reserve', fn ($r) => $r->where('lottery_id', $lotteryId));
        }
        $setIds = $setQuery->pluck('id')->all();

        $sellerIds = $sellers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pendingBySeller = app(SellerLiquidationService::class)->getPendingLiquidationBySellerLottery(
            $sellerIds,
            $lotteryId,
            $reserveId > 0 ? $this->reserveIdsForInventoryPool($reserveId) : null
        );

        $partStats = [];
        if (! empty($setIds)) {
            $rows = Participation::query()
                ->whereIn('set_id', $setIds)
                ->whereIn('seller_id', $sellerIds)
                ->selectRaw("seller_id, COUNT(*) as total, SUM(CASE WHEN status IN ('vendida', 'pagada') THEN 1 ELSE 0 END) as vendidas, SUM(CASE WHEN status IN ('disponible', 'asignada') THEN 1 ELSE 0 END) as disponibles")
                ->groupBy('seller_id')
                ->get();
            foreach ($rows as $r) {
                $partStats[(int) $r->seller_id] = [
                    'asignadas' => (int) $r->total,
                    'vendidas' => (int) $r->vendidas,
                    'disponibles' => (int) $r->disponibles,
                ];
            }
        }

        $returnedBySeller = DevolutionDetail::query()
            ->selectRaw('devolutions.seller_id, COUNT(devolution_details.id) as total')
            ->join('devolutions', 'devolutions.id', '=', 'devolution_details.devolution_id')
            ->where('devolutions.entity_id', $entityId)
            ->where('devolutions.lottery_id', $lotteryId)
            ->whereIn('devolutions.seller_id', $sellerIds)
            ->whereIn('devolution_details.action', ['devolver', 'devolver_vendedor'])
            ->groupBy('devolutions.seller_id')
            ->pluck('total', 'devolutions.seller_id');

        $canManage = ! $user->isEntityPanelReadOnly() && $user->canManageEntityDevolutions($entityId);
        $result = [];

        foreach ($sellers as $seller) {
            $sid = (int) $seller->id;
            $stats = $partStats[$sid] ?? ['asignadas' => 0, 'vendidas' => 0, 'disponibles' => 0];
            $devueltas = (int) ($returnedBySeller[$sid] ?? 0);
            $pending = round((float) ($pendingBySeller[$sid] ?? 0), 2);

            if ($stats['asignadas'] === 0 && $devueltas === 0 && $pending <= 0) {
                continue;
            }

            $name = trim(implode(' ', array_filter([$seller->name, $seller->last_name, $seller->last_name2])));
            if ($name === '' && $seller->user) {
                $name = trim(implode(' ', array_filter([$seller->user->name, $seller->user->last_name, $seller->user->last_name2])));
            }

            $isLiquidated = $stats['disponibles'] === 0 && $pending <= 0.009;
            $canDevolution = $canManage && $stats['disponibles'] > 0;
            $canLiquidate = $canManage && $stats['disponibles'] === 0 && $pending > 0.009;
            $latestSellerDevId = Devolution::query()
                ->where('entity_id', $entityId)
                ->where('lottery_id', $lotteryId)
                ->where('seller_id', $sid)
                ->orderByDesc('id')
                ->value('id');

            $result[] = [
                'seller_id' => $sid,
                'name' => $name !== '' ? $name : ('Vendedor #'.$sid),
                'asignadas' => $stats['asignadas'] + $devueltas,
                'vendidas' => $stats['vendidas'],
                'disponibles' => $stats['disponibles'],
                'devueltas' => $devueltas,
                'pending_amount' => $pending,
                'estado' => $isLiquidated ? 'Liquidado' : 'Pendiente',
                'can_devolution' => $canDevolution,
                'can_liquidate' => $canLiquidate,
                'pdf_url' => $latestSellerDevId ? route('devolutions.pdf', $latestSellerDevId) : null,
                'devolution_url' => route('devolutions.create', [
                    'entity_id' => $entityId,
                    'lottery_id' => $lotteryId,
                    'reserve_id' => $reserveId ?: null,
                    'seller_id' => $sid,
                    'tipo' => 'vendedor',
                ]),
                'liquidate_url' => route('devolutions.create', [
                    'entity_id' => $entityId,
                    'lottery_id' => $lotteryId,
                    'reserve_id' => $reserveId ?: null,
                    'seller_id' => $sid,
                    'tipo' => 'vendedor',
                    'step' => 'liquidacion',
                ]),
            ];
        }

        usort($result, fn ($a, $b) => [$b['disponibles'], $b['pending_amount']] <=> [$a['disponibles'], $a['pending_amount']]);

        return response()->json([
            'success' => true,
            'sellers' => $result,
        ]);
    }

    /**
     * Listado unificado de justificantes PDF (devoluciones, apuntes económicos y liquidación final).
     */
    public function getDocuments(Request $request): JsonResponse
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $entityId = (int) $request->query('entity_id');
        $lotteryId = (int) $request->query('lottery_id');
        $reserveId = (int) $request->query('reserve_id');
        $tipo = $request->query('tipo') === 'vendedor' ? 'vendedor' : 'administracion';
        $sellerId = (int) $request->query('seller_id', 0) ?: null;
        $user = $this->currentUser();

        if (! $entityId || ! $lotteryId || ! $reserveId) {
            return response()->json(['success' => false, 'message' => 'Faltan parámetros.'], 422);
        }
        if (! $user->canAccessEntity($entityId) || ! $user->canViewDevolutionForEntity($entityId)) {
            return response()->json(['success' => false, 'message' => 'Sin acceso a esta entidad.'], 403);
        }

        $reserveIds = $this->reserveIdsForInventoryPool($reserveId);
        $devQuery = Devolution::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->where(function ($q) use ($reserveIds) {
                $q->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
            })
            ->with(['seller:id,name,last_name,seller_type,email', 'payments'])
            ->orderByDesc('id');

        if ($tipo === 'vendedor') {
            if ($sellerId) {
                $devQuery->where('seller_id', $sellerId);
            } else {
                $devQuery->whereNotNull('seller_id');
            }
        } else {
            $devQuery->whereNull('seller_id');
        }

        $devolutions = $devQuery->get();
        $devList = [];
        $economicList = [];

        foreach ($devolutions as $dev) {
            $sellerName = $dev->seller
                ? trim(implode(' ', array_filter([$dev->seller->name, $dev->seller->last_name])))
                : null;
            if ((int) $dev->total_participations > 0) {
                $isOfflineSeller = $dev->seller && $dev->seller->seller_type === 'externo';
                $isOnlineSeller = $dev->seller && ! $isOfflineSeller;
                $devList[] = [
                    'id' => $dev->id,
                    'code' => '#DEV'.str_pad((string) $dev->id, 4, '0', STR_PAD_LEFT),
                    'date' => $dev->devolution_date ? Carbon::parse($dev->devolution_date)->format('d/m/Y') : ($dev->created_at?->format('d/m/Y') ?? '—'),
                    'seller_name' => $sellerName,
                    'seller_email' => $dev->seller?->email,
                    'is_offline_seller' => $isOfflineSeller,
                    'is_online_seller' => $isOnlineSeller,
                    'seller_signed_at' => $dev->seller_signed_at ? $dev->seller_signed_at->format('d/m/Y H:i') : null,
                    'seller_accepted_at' => $dev->seller_accepted_at ? $dev->seller_accepted_at->format('d/m/Y H:i') : null,
                    'total_participations' => (int) $dev->total_participations,
                    'reason' => $dev->return_reason ?? 'Devolución',
                    'pdf_url' => route('devolutions.pdf', $dev->id),
                    'sign_url' => route('devolutions.sign', $dev->id),
                    'send_email_url' => route('devolutions.send-signed-email', $dev->id),
                ];
            }
            foreach ($dev->payments as $p) {
                $amount = (float) $p->amount;
                $economicList[] = [
                    'id' => $p->id,
                    'devolution_id' => $dev->id,
                    'date' => $p->payment_date ? Carbon::parse($p->payment_date)->format('d/m/Y H:i') : ($p->created_at?->format('d/m/Y H:i') ?? '—'),
                    'type' => $amount < 0 ? 'Devolución superávit (Admin → Entidad)' : ($sellerName ? "Pago vendedor ({$sellerName})" : 'Pago (Entidad → Admin)'),
                    'method' => ucfirst((string) $p->payment_method),
                    'amount' => $amount,
                    'notes' => $p->notes ?? '',
                    'pdf_url' => route('devolutions.economic-entry-pdf', $p->id),
                    'can_delete' => $tipo !== 'vendedor' && ($user->isSuperAdmin() || $user->isAdministration()),
                ];
            }
        }

        if ($tipo === 'vendedor') {
            $entitySellerIds = $sellerId
                ? [$sellerId]
                : Seller::query()->whereHas('entities', fn ($q) => $q->where('entities.id', $entityId))->pluck('id')->all();

            $ssQuery = SellerSettlement::query()
                ->where('lottery_id', $lotteryId)
                ->whereIn('seller_id', $entitySellerIds ?: [0])
                ->with(['seller:id,name,last_name,last_name2,seller_type,email', 'payments'])
                ->orderByDesc('id');
            if (! empty($reserveIds)) {
                $ssQuery->where(function ($q) use ($reserveIds) {
                    $q->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
                });
            }
            $devIdsInPool = $devolutions->pluck('id')->all();
            foreach ($ssQuery->get() as $ss) {
                // Evitar duplicar si el pago ya se registró vía DevolutionPayment en la misma devolución
                if ($ss->notes && preg_match('/Pago en devoluci[oó]n #(\d+)/i', (string) $ss->notes, $m) && in_array((int) $m[1], $devIdsInPool, true)) {
                    $hasDevPayments = $devolutions->firstWhere('id', (int) $m[1])?->payments?->isNotEmpty() ?? false;
                    if ($hasDevPayments) {
                        continue;
                    }
                }
                $sName = $ss->seller
                    ? trim(implode(' ', array_filter([$ss->seller->name, $ss->seller->last_name, $ss->seller->last_name2])))
                    : 'Vendedor';
                $isOff = $ss->seller && $ss->seller->seller_type === 'externo';
                $isOn = $ss->seller && ! $isOff;
                foreach ($ss->payments as $sp) {
                    $amt = (float) $sp->amount;
                    $economicList[] = [
                        'id' => 'SS-'.$sp->id,
                        'seller_settlement_id' => $ss->id,
                        'code' => 'LIQ-V-'.str_pad((string) $sp->id, 4, '0', STR_PAD_LEFT),
                        'date' => $sp->payment_date ? Carbon::parse($sp->payment_date)->format('d/m/Y H:i') : ($sp->created_at?->format('d/m/Y H:i') ?? '—'),
                        'type' => "Pago vendedor ({$sName})",
                        'method' => ucfirst((string) ($sp->payment_method ?? '—')),
                        'amount' => $amt,
                        'notes' => $sp->notes ?: ($ss->notes ?: ''),
                        'is_offline_seller' => $isOff,
                        'is_online_seller' => $isOn,
                        'seller_signed_at' => $ss->seller_signed_at ? $ss->seller_signed_at->format('d/m/Y H:i') : null,
                        'seller_accepted_at' => $ss->seller_accepted_at ? $ss->seller_accepted_at->format('d/m/Y H:i') : null,
                        'seller_email' => $ss->seller?->email,
                        'pdf_url' => route('devolutions.seller-payment-pdf', $sp->id),
                        'sign_url' => route('devolutions.seller-settlements.sign', $ss->id),
                        'send_email_url' => route('devolutions.seller-settlements.send-signed-email', $ss->id),
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'devolutions' => $devList,
            'economic_entries' => $economicList,
            'final_settlement_pdf_url' => route('devolutions.final-settlement-pdf', [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
                'reserve_id' => $reserveId,
                'tipo' => $tipo,
            ]),
        ]);
    }

    /**
     * Descarga pública firmada del PDF de devolución desde el código QR impreso.
     */
    public function qrDownloadDevolution(int $id, \App\Services\DevolutionSinglePdfService $pdfHelper)
    {
        Devolution::findOrFail($id);
        $built = $pdfHelper->build($id);

        return response($built['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$built['filename'].'"',
        ]);
    }

    /**
     * Descarga pública firmada del justificante de apunte económico desde el código QR impreso.
     */
    public function qrDownloadEconomicEntry(int $paymentId, \App\Services\DevolutionSinglePdfService $pdfHelper)
    {
        $systemUser = User::where('role', 'super_admin')->first() ?? User::firstOrFail();

        return $this->renderEconomicEntryPdfResponse($paymentId, $pdfHelper, $systemUser, false);
    }

    /**
     * Descarga pública firmada del PDF de liquidación final desde el código QR impreso.
     */
    public function qrDownloadFinalSettlement(
        int $entityId,
        int $lotteryId,
        int $reserveId,
        string $tipo,
        \App\Services\DevolutionSinglePdfService $pdfHelper
    ) {
        $systemUser = User::where('role', 'super_admin')->first() ?? User::firstOrFail();
        $normalizedTipo = $tipo === 'vendedor' ? 'vendedor' : 'administracion';

        return $this->renderFinalSettlementPdfResponse($entityId, $lotteryId, $reserveId, $normalizedTipo, $pdfHelper, $systemUser, false);
    }

    /**
     * Descarga pública firmada del justificante de pago de vendedor desde el código QR impreso.
     */
    public function qrDownloadSellerPayment(int $settlementPaymentId, \App\Services\DevolutionSinglePdfService $pdfHelper)
    {
        $systemUser = User::where('role', 'super_admin')->first() ?? User::firstOrFail();

        return $this->renderSellerSettlementPaymentPdfResponse($settlementPaymentId, $pdfHelper, $systemUser, false);
    }

    /**
     * Descarga el justificante PDF de un pago registrado en SellerSettlementPayment (Vendedor → Entidad).
     */
    public function downloadSellerSettlementPaymentPdf(int $settlementPaymentId, \App\Services\DevolutionSinglePdfService $pdfHelper)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        return $this->renderSellerSettlementPaymentPdfResponse($settlementPaymentId, $pdfHelper, $this->currentUser(), true);
    }

    private function renderSellerSettlementPaymentPdfResponse(
        int $settlementPaymentId,
        \App\Services\DevolutionSinglePdfService $pdfHelper,
        User $user,
        bool $enforceAccess
    ) {
        $sp = SellerSettlementPayment::with([
            'settlement.lottery',
            'settlement.seller.entities.managers.user',
        ])->findOrFail($settlementPaymentId);
        $ss = $sp->settlement;
        $entity = $ss?->seller?->entities?->first();
        $entityId = (int) ($entity?->id ?? 0);
        if (! $ss || ($enforceAccess && (! $entityId || ! $user->canViewDevolutionForEntity($entityId)))) {
            abort(403, 'Sin acceso a este justificante.');
        }

        $lotteryId = (int) $ss->lottery_id;
        $sellerId = (int) $ss->seller_id;

        $primaryManager = $entity?->managers?->sortByDesc('is_primary')->first()?->user;
        $responsibleName = $primaryManager
            ? trim(implode(' ', array_filter([$primaryManager->name, $primaryManager->last_name, $primaryManager->last_name2])))
            : '—';
        $responsibleDni = $primaryManager?->dni ?: ($primaryManager?->nif_cif ?: '—');
        $entityCif = $entity?->nif_cif ?: '—';
        $sellerName = $ss->seller
            ? trim(implode(' ', array_filter([$ss->seller->name, $ss->seller->last_name, $ss->seller->last_name2])))
            : '—';

        $entryAmount = (float) $sp->amount;
        $isRefund = $entryAmount < 0;
        $entryCode = 'LIQ-V-'.str_pad((string) $sp->id, 4, '0', STR_PAD_LEFT);
        $typeLabel = $isRefund ? 'Devolución a Vendedor' : 'Pago de Vendedor → Entidad';
        $dateLabel = $sp->payment_date
            ? Carbon::parse($sp->payment_date)->format('d/m/Y H:i')
            : ($sp->created_at?->format('d/m/Y H:i') ?? '—');
        $methodLabel = ucfirst((string) ($sp->payment_method ?? '—'));

        $settlementService = app(SellerSettlementRegistrationService::class);
        $eligible = $settlementService->eligibleParticipations($sellerId, $lotteryId);
        $totalExpected = round((float) $eligible->sum(fn ($p) => SellerSettlementRegistrationService::participationPrice($p)), 2);
        $pagosNetos = round($settlementService->previousPaid($sellerId, $lotteryId), 2);
        $saldo = round($totalExpected - $pagosNetos, 2);
        $saldoColor = $saldo > 0.009 ? 'debt' : ($saldo < -0.009 ? 'surplus' : 'zero');
        $estado = abs($saldo) <= 0.009 ? 'Liquidado' : 'Pendiente';

        $setIds = Set::where('entity_id', $entityId)
            ->whereHas('reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->pluck('id')
            ->all();
        $firstSet = ! empty($setIds) ? Set::whereIn('id', $setIds)->first(['id', 'reserve_id', 'set_number', 'set_name', 'played_amount', 'donation_amount']) : null;
        $reserveId = (int) ($firstSet?->reserve_id ?? 0);
        $reserve = $reserveId ? Reserve::find($reserveId, ['id', 'reservation_numbers']) : null;
        $nums = $reserve?->reservation_numbers;
        $reservationNumbers = is_array($nums)
            ? implode(' · ', array_values(array_filter($nums, fn ($n) => trim((string) $n) !== '')))
            : (string) ($nums ?? '—');
        if ($reservationNumbers === '') {
            $reservationNumbers = '—';
        }

        $allSettlements = SellerSettlement::where('lottery_id', $lotteryId)
            ->where('seller_id', $sellerId)
            ->with('payments')
            ->orderBy('id')
            ->get();
        $entriesHistory = [];
        foreach ($allSettlements as $sItem) {
            foreach ($sItem->payments as $pItem) {
                $amt = (float) $pItem->amount;
                $entriesHistory[] = [
                    'code' => 'LIQ-V-'.str_pad((string) $pItem->id, 4, '0', STR_PAD_LEFT),
                    'date' => $pItem->payment_date ? Carbon::parse($pItem->payment_date)->format('d/m/Y H:i') : ($pItem->created_at?->format('d/m/Y H:i') ?? '—'),
                    'type' => 'Pago vendedor',
                    'method' => ucfirst((string) ($pItem->payment_method ?? '—')),
                    'notes' => $pItem->notes ?: ($sItem->notes ?: '—'),
                    'amount' => $amt,
                    'is_current' => (int) $pItem->id === (int) $sp->id,
                ];
            }
        }

        $logoDataUri = $pdfHelper->fileToDataUri(public_path('logo.svg'), 'image/svg+xml')
            ?: $pdfHelper->fileToDataUri(public_path('logo_menu.svg'), 'image/svg+xml');
        $qrDataUri = $pdfHelper->buildQrDataUri(\Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.seller-payment', [
            'settlementPaymentId' => $sp->id,
        ]));

        $isOfflineSeller = $ss->seller && $ss->seller->seller_type === 'externo';
        $isOnlineSeller = $ss->seller && ! $isOfflineSeller;
        $sellerDni = $ss->seller?->dni ?: ($ss->seller?->nif_cif ?: '—');
        $sellerSignatureDataUri = null;
        if (! empty($ss->seller_signature_path)) {
            $sPath = storage_path('app/public/'.ltrim((string) $ss->seller_signature_path, '/'));
            $sellerSignatureDataUri = $pdfHelper->fileToDataUri($sPath, 'image/png');
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('devolutions.economic_entry_pdf', [
            'entryCode' => $entryCode,
            'entityName' => $entity?->name ?? '—',
            'lotteryName' => $ss->lottery?->name ?? '—',
            'responsibleName' => $responsibleName !== '' ? $responsibleName : '—',
            'responsibleDni' => $responsibleDni,
            'entityCif' => $entityCif,
            'sellerName' => $sellerName,
            'sellerDni' => $sellerDni,
            'isOfflineSeller' => $isOfflineSeller,
            'isOnlineSeller' => $isOnlineSeller,
            'sellerSignatureDataUri' => $sellerSignatureDataUri,
            'sellerSignedAtLabel' => $ss->seller_signed_at ? $ss->seller_signed_at->format('d/m/Y H:i') : null,
            'sellerAcceptedAtLabel' => $ss->seller_accepted_at ? $ss->seller_accepted_at->format('d/m/Y H:i') : null,
            'typeLabel' => $typeLabel,
            'dateLabel' => $dateLabel,
            'methodLabel' => $methodLabel,
            'entryNotes' => $sp->notes ?: ($ss->notes ?: '—'),
            'reserveId' => $reserveId,
            'entryAmount' => $entryAmount,
            'isRefund' => $isRefund,
            'playedExpected' => $totalExpected,
            'pagosNetos' => $pagosNetos,
            'saldo' => $saldo,
            'saldoColor' => $saldoColor,
            'estado' => $estado,
            'soldDonation' => 0.0,
            'pvpAmount' => $totalExpected,
            'lotteryAmount' => $totalExpected,
            'reservationNumbers' => $reservationNumbers,
            'unitPlayed' => round((float) ($firstSet?->played_amount ?? 0), 2),
            'unitDonation' => round((float) ($firstSet?->donation_amount ?? 0), 2),
            'serieLabel' => $firstSet?->set_name ?: ($firstSet ? 'Set #'.$firstSet->set_number : '—'),
            'designImageDataUri' => $pdfHelper->resolveDesignDataUri($setIds),
            'logoDataUri' => $logoDataUri,
            'qrDataUri' => $qrDataUri,
            'icons' => $pdfHelper->buildIcons(),
            'entriesHistory' => $entriesHistory,
            'generatedAt' => Carbon::now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="justificante_pago_vendedor_'.$sp->id.'.pdf"',
        ]);
    }

    /**
     * Descarga el justificante PDF de un apunte económico concreto.
     */
    public function downloadEconomicEntryPdf(int $paymentId, \App\Services\DevolutionSinglePdfService $pdfHelper)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        return $this->renderEconomicEntryPdfResponse($paymentId, $pdfHelper, $this->currentUser(), true);
    }

    private function renderEconomicEntryPdfResponse(
        int $paymentId,
        \App\Services\DevolutionSinglePdfService $pdfHelper,
        User $user,
        bool $enforceAccess
    ) {
        $payment = DevolutionPayment::with(['devolution.entity.managers.user', 'devolution.lottery', 'devolution.reserve', 'devolution.seller'])->findOrFail($paymentId);
        $dev = $payment->devolution;
        if (! $dev || ($enforceAccess && ! $user->canViewDevolutionForEntity((int) $dev->entity_id))) {
            abort(403, 'Sin acceso a este justificante.');
        }

        $entityId = (int) $dev->entity_id;
        $lotteryId = (int) $dev->lottery_id;
        $reserveId = (int) ($dev->resolvedReserveId() ?: 0);

        $primaryManager = $dev->entity?->managers?->sortByDesc('is_primary')->first()?->user;
        $responsibleName = $primaryManager
            ? trim(implode(' ', array_filter([$primaryManager->name, $primaryManager->last_name, $primaryManager->last_name2])))
            : '—';
        $responsibleDni = $primaryManager?->dni ?: ($primaryManager?->nif_cif ?: '—');
        $entityCif = $dev->entity?->nif_cif ?: '—';
        $sellerName = $dev->seller
            ? trim(implode(' ', array_filter([$dev->seller->name, $dev->seller->last_name, $dev->seller->last_name2])))
            : null;

        $entryAmount = (float) $payment->amount;
        $isRefund = $entryAmount < 0;
        $entryCode = 'APU-'.str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
        $typeLabel = $isRefund
            ? 'Devolución de superávit (Administración → Entidad)'
            : ($dev->seller ? 'Pago de Vendedor → Entidad' : 'Pago de Entidad → Administración');
        $dateLabel = $payment->payment_date
            ? Carbon::parse($payment->payment_date)->format('d/m/Y H:i')
            : ($payment->created_at?->format('d/m/Y H:i') ?? '—');
        $methodLabel = ucfirst((string) ($payment->payment_method ?? '—'));

        // Situación económica consolidada del bloque (mismos datos que el panel)
        $isSellerFlow = $dev->seller_id !== null;
        $rows = $isSellerFlow
            ? $this->buildConsolidatedSellerDevolutionRows($user, $entityId, $reserveId ?: null)
            : $this->buildConsolidatedDevolutionRows($user, $entityId, $reserveId ?: null);
        $summaryRow = collect($rows)->firstWhere('anchor_reserve_id', $reserveId) ?? ($rows[0] ?? null);

        $playedExpected = (float) ($summaryRow['played_exact'] ?? $summaryRow['played_expected'] ?? 0);
        $lotteryExpected = (float) ($summaryRow['played_expected'] ?? 0);
        $pagosNetos = (float) ($summaryRow['pagos_netos'] ?? 0);
        $saldo = (float) ($summaryRow['saldo'] ?? 0);
        $saldoColor = (string) ($summaryRow['saldo_color'] ?? 'zero');
        $estado = (string) ($summaryRow['estado'] ?? 'Pendiente');

        $reserveIds = $reserveId ? $this->reserveIdsForInventoryPool($reserveId) : [];
        $setIds = ! empty($reserveIds)
            ? Set::whereIn('reserve_id', $reserveIds)->pluck('id')->all()
            : [];
        $setsInfo = ! empty($setIds) ? Set::whereIn('id', $setIds)->get(['id', 'set_number', 'set_name', 'played_amount', 'donation_amount']) : collect();
        $firstSet = $setsInfo->first();

        $soldDonation = 0.0;
        if (! empty($setIds)) {
            $soldBySet = Participation::whereIn('set_id', $setIds)->sold()->selectRaw('set_id, COUNT(*) as c')->groupBy('set_id')->pluck('c', 'set_id');
            foreach ($setsInfo as $st) {
                $soldDonation += (int) ($soldBySet[$st->id] ?? 0) * round((float) ($st->donation_amount ?? 0), 2);
            }
        }
        $lotteryAmount = $lotteryExpected > 0.009
            ? $lotteryExpected
            : self::roundUpToDecimo($playedExpected, $dev->lottery);
        $pvpAmount = round($playedExpected + $soldDonation, 2);

        $nums = $dev->reserve?->reservation_numbers;
        $reservationNumbers = is_array($nums)
            ? implode(' · ', array_values(array_filter($nums, fn ($n) => trim((string) $n) !== '')))
            : (string) ($nums ?? '—');
        if ($reservationNumbers === '') {
            $reservationNumbers = '—';
        }

        // Historial completo de apuntes económicos del bloque
        $devHistoryQuery = Devolution::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->with('payments')
            ->orderBy('id');
        if ($isSellerFlow) {
            $devHistoryQuery->whereNotNull('seller_id');
        } else {
            $devHistoryQuery->whereNull('seller_id');
        }
        if (! empty($reserveIds)) {
            $devHistoryQuery->where(function ($q) use ($reserveIds) {
                $q->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
            });
        }
        $entriesHistory = [];
        /** @var Devolution $dItem */
        foreach ($devHistoryQuery->get() as $dItem) {
            foreach ($dItem->payments as $pItem) {
                $amt = (float) $pItem->amount;
                $entriesHistory[] = [
                    'code' => 'APU-'.str_pad((string) $pItem->id, 4, '0', STR_PAD_LEFT),
                    'date' => $pItem->payment_date ? Carbon::parse($pItem->payment_date)->format('d/m/Y H:i') : ($pItem->created_at?->format('d/m/Y H:i') ?? '—'),
                    'type' => $amt < 0 ? 'Devolución superávit' : ($dItem->seller_id ? 'Pago vendedor' : 'Pago entidad → admin'),
                    'method' => ucfirst((string) ($pItem->payment_method ?? '—')),
                    'notes' => $pItem->notes ?: '—',
                    'amount' => $amt,
                    'is_current' => (int) $pItem->id === (int) $payment->id,
                ];
            }
        }

        $logoDataUri = $pdfHelper->fileToDataUri(public_path('logo.svg'), 'image/svg+xml')
            ?: $pdfHelper->fileToDataUri(public_path('logo_menu.svg'), 'image/svg+xml');
        $qrDataUri = $pdfHelper->buildQrDataUri(\Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.economic-entry', [
            'paymentId' => $payment->id,
        ]));

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('devolutions.economic_entry_pdf', [
            'entryCode' => $entryCode,
            'entityName' => $dev->entity?->name ?? '—',
            'lotteryName' => $dev->lottery?->name ?? '—',
            'responsibleName' => $responsibleName !== '' ? $responsibleName : '—',
            'responsibleDni' => $responsibleDni,
            'entityCif' => $entityCif,
            'sellerName' => $sellerName,
            'typeLabel' => $typeLabel,
            'dateLabel' => $dateLabel,
            'methodLabel' => $methodLabel,
            'entryNotes' => $payment->notes ?: '—',
            'reserveId' => $reserveId,
            'entryAmount' => $entryAmount,
            'isRefund' => $isRefund,
            'playedExpected' => round($playedExpected, 2),
            'pagosNetos' => round($pagosNetos, 2),
            'saldo' => round($saldo, 2),
            'saldoColor' => $saldoColor,
            'estado' => $estado,
            'soldDonation' => round($soldDonation, 2),
            'pvpAmount' => $pvpAmount,
            'lotteryAmount' => $lotteryAmount,
            'reservationNumbers' => $reservationNumbers,
            'unitPlayed' => round((float) ($firstSet?->played_amount ?? 0), 2),
            'unitDonation' => round((float) ($firstSet?->donation_amount ?? 0), 2),
            'serieLabel' => $firstSet?->set_name ?: ($firstSet ? 'Set #'.$firstSet->set_number : '—'),
            'designImageDataUri' => $pdfHelper->resolveDesignDataUri($setIds),
            'logoDataUri' => $logoDataUri,
            'qrDataUri' => $qrDataUri,
            'icons' => $pdfHelper->buildIcons(),
            'entriesHistory' => $entriesHistory,
            'generatedAt' => Carbon::now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="justificante_apunte_'.$payment->id.'.pdf"',
        ]);
    }

    /**
     * Descarga el PDF resumen de la liquidación económica final de una entidad/sorteo/reserva.
     */
    public function downloadFinalSettlementPdf(Request $request, \App\Services\DevolutionSinglePdfService $pdfHelper)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $entityId = (int) $request->query('entity_id');
        $lotteryId = (int) $request->query('lottery_id');
        $reserveId = (int) $request->query('reserve_id');
        $tipo = $request->query('tipo') === 'vendedor' ? 'vendedor' : 'administracion';

        if (! $entityId || ! $lotteryId || ! $reserveId) {
            abort(422, 'Faltan parámetros.');
        }

        return $this->renderFinalSettlementPdfResponse($entityId, $lotteryId, $reserveId, $tipo, $pdfHelper, $this->currentUser(), true);
    }

    private function renderFinalSettlementPdfResponse(
        int $entityId,
        int $lotteryId,
        int $reserveId,
        string $tipo,
        \App\Services\DevolutionSinglePdfService $pdfHelper,
        User $user,
        bool $enforceAccess
    ) {
        $isSellerFlow = $tipo === 'vendedor';

        if ($enforceAccess && (! $user->canAccessEntity($entityId) || ! $user->canViewDevolutionForEntity($entityId))) {
            abort(403, 'Sin acceso a esta entidad.');
        }

        $rows = $isSellerFlow
            ? $this->buildConsolidatedSellerDevolutionRows($user, $entityId, $reserveId)
            : $this->buildConsolidatedDevolutionRows($user, $entityId, $reserveId);
        $row = collect($rows)->firstWhere('anchor_reserve_id', $reserveId) ?? ($rows[0] ?? null);
        if (! $row) {
            abort(404, 'No se encontró información de liquidación.');
        }

        $entity = Entity::with('managers.user')->find($entityId);
        $lottery = Lottery::find($lotteryId);
        $reserve = Reserve::find($reserveId);

        $primaryManager = $entity?->managers?->sortByDesc('is_primary')->first()?->user;
        $responsibleName = $primaryManager
            ? trim(implode(' ', array_filter([$primaryManager->name, $primaryManager->last_name, $primaryManager->last_name2])))
            : '—';
        $responsibleDni = $primaryManager?->dni ?: ($primaryManager?->nif_cif ?: '—');
        $entityCif = $entity?->nif_cif ?: '—';

        $reserveIds = $this->reserveIdsForInventoryPool($reserveId);
        $setIds = ! empty($reserveIds)
            ? Set::whereIn('reserve_id', $reserveIds)->pluck('id')->all()
            : [];
        $setsInfo = ! empty($setIds)
            ? Set::whereIn('id', $setIds)->get(['id', 'set_number', 'set_name', 'played_amount', 'donation_amount'])
            : collect();
        $firstSet = $setsInfo->first();

        $baseQuery = ! empty($setIds)
            ? Participation::whereIn('set_id', $setIds)
            : Participation::whereRaw('1 = 0');
        if ($isSellerFlow) {
            $baseQuery->whereNotNull('seller_id');
        }

        $fisicas = (clone $baseQuery)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->count();
        $digitales = (clone $baseQuery)->whereRaw("participation_code LIKE '1D/%'")->count();
        $vendidasFisicas = (clone $baseQuery)->sold()->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->count();
        $vendidasDigitales = (clone $baseQuery)->sold()->whereRaw("participation_code LIKE '1D/%'")->count();
        $devueltasFisicas = (clone $baseQuery)->where('status', 'devuelta')->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->count();
        $devueltasDigitales = (clone $baseQuery)->where('status', 'devuelta')->whereRaw("participation_code LIKE '1D/%'")->count();

        $counts = [
            'total' => (int) ($row['total_participaciones'] ?? 0),
            'fisicas' => $fisicas,
            'digitales' => $digitales,
            'vendidas' => (int) ($row['vendidas'] ?? 0),
            'vendidas_fisicas' => $vendidasFisicas,
            'vendidas_digitales' => $vendidasDigitales,
            'devueltas' => (int) ($row['devueltas'] ?? 0),
            'devueltas_fisicas' => $devueltasFisicas,
            'devueltas_digitales' => $devueltasDigitales,
            'disponibles' => (int) ($row['disponibles'] ?? 0),
            'anuladas' => (int) ($row['anuladas'] ?? 0),
        ];
        $hasDigital = $digitales > 0;

        $playedExpected = (float) ($row['played_exact'] ?? $row['played_expected'] ?? 0);
        $lotteryAmount = (float) ($row['played_expected'] ?? 0);
        $pagosNetos = (float) ($row['pagos_netos'] ?? 0);
        $saldo = (float) ($row['saldo'] ?? 0);
        $saldoColor = (string) ($row['saldo_color'] ?? 'zero');

        $soldDonation = 0.0;
        if (! $isSellerFlow && ! empty($setIds)) {
            $soldBySet = Participation::whereIn('set_id', $setIds)->sold()->selectRaw('set_id, COUNT(*) as c')->groupBy('set_id')->pluck('c', 'set_id');
            foreach ($setsInfo as $st) {
                $soldDonation += (int) ($soldBySet[$st->id] ?? 0) * round((float) ($st->donation_amount ?? 0), 2);
            }
        }
        $pvpAmount = round($playedExpected + $soldDonation, 2);

        $devQuery = Devolution::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->where(function ($q) use ($reserveIds) {
                $q->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
            })
            ->with('payments')
            ->orderBy('id');
        if ($isSellerFlow) {
            $devQuery->whereNotNull('seller_id');
        } else {
            $devQuery->whereNull('seller_id');
        }

        $entriesHistory = [];
        /** @var Devolution $dev */
        foreach ($devQuery->get() as $dev) {
            foreach ($dev->payments as $p) {
                $amt = (float) $p->amount;
                $entriesHistory[] = [
                    'code' => 'APU-'.str_pad((string) $p->id, 4, '0', STR_PAD_LEFT),
                    'date' => $p->payment_date ? Carbon::parse($p->payment_date)->format('d/m/Y H:i') : ($p->created_at?->format('d/m/Y H:i') ?? '—'),
                    'type' => $amt < 0 ? 'Devolución superávit' : ($isSellerFlow ? 'Pago vendedor' : 'Pago entidad → admin'),
                    'method' => ucfirst((string) ($p->payment_method ?? '—')),
                    'notes' => $p->notes ?: '—',
                    'amount' => $amt,
                ];
            }
        }

        $settlementCode = 'LIQ-'.str_pad((string) $reserveId, 4, '0', STR_PAD_LEFT);
        $logoDataUri = $pdfHelper->fileToDataUri(public_path('logo.svg'), 'image/svg+xml')
            ?: $pdfHelper->fileToDataUri(public_path('logo_menu.svg'), 'image/svg+xml');
        $qrDataUri = $pdfHelper->buildQrDataUri(\Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.final-settlement', [
            'entityId' => $entityId,
            'lotteryId' => $lotteryId,
            'reserveId' => $reserveId,
            'tipo' => $tipo,
        ]));

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('devolutions.final_settlement_pdf', [
            'settlementCode' => $settlementCode,
            'subtitle' => $isSellerFlow
                ? 'Documento oficial de liquidación de vendedores a entidad'
                : 'Documento oficial de cierre económico de entidad a administración',
            'modeLabel' => $isSellerFlow ? 'Vendedores → Entidad' : 'Entidad → Administración',
            'isSellerFlow' => $isSellerFlow,
            'entityName' => $row['entity_name'] ?? ($entity?->name ?? '—'),
            'responsibleName' => $responsibleName !== '' ? $responsibleName : '—',
            'responsibleDni' => $responsibleDni,
            'entityCif' => $entityCif,
            'lotteryName' => $row['lottery_name'] ?? ($lottery?->name ?? '—'),
            'reserveId' => $reserveId,
            'reservationNumbers' => $row['numero_label'] ?? '—',
            'estado' => $row['estado'] ?? 'Pendiente',
            'counts' => $counts,
            'hasDigital' => $hasDigital,
            'playedExpected' => round($playedExpected, 2),
            'soldDonation' => round($soldDonation, 2),
            'pvpAmount' => $pvpAmount,
            'lotteryAmount' => round($lotteryAmount, 2),
            'pagosNetos' => round($pagosNetos, 2),
            'saldo' => round($saldo, 2),
            'saldoColor' => $saldoColor,
            'unitPlayed' => round((float) ($firstSet?->played_amount ?? 0), 2),
            'unitDonation' => round((float) ($firstSet?->donation_amount ?? 0), 2),
            'serieLabel' => $firstSet?->set_name ?: ($firstSet ? 'Set #'.$firstSet->set_number : '—'),
            'designImageDataUri' => $pdfHelper->resolveDesignDataUri($setIds),
            'logoDataUri' => $logoDataUri,
            'qrDataUri' => $qrDataUri,
            'icons' => $pdfHelper->buildIcons(),
            'entriesHistory' => $entriesHistory,
            'generatedAt' => Carbon::now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="liquidacion_final_'.$entityId.'_'.$reserveId.'.pdf"',
        ]);
    }

    /**
     * Rangos de participaciones disponibles para devolver en una reserva (numeración global de la reserva).
     * Para devolución vendedor: participaciones asignadas a ese vendedor en la reserva.
     * Sin seller_id: no se devuelven rangos (o se podrían devolver participaciones disponibles de la entidad).
     */
    public function getAvailableRangesForReserve(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $reserveId = $request->get('reserve_id');
        $sellerId = $request->get('seller_id');

        if (! $reserveId) {
            return response()->json(['success' => true, 'available_ranges' => []]);
        }

        $reserve = Reserve::forUser(auth()->user())->find($reserveId);
        if (! $reserve) {
            return response()->json(['success' => true, 'available_ranges' => []]);
        }

        if (! $this->currentUser()->canViewDevolutionForEntity((int) $reserve->entity_id)) {
            return response()->json(['success' => true, 'available_ranges' => []]);
        }

        if ($sellerId && !$this->currentUser()->canAccessSeller((int) $sellerId)) {
            return response()->json(['success' => true, 'available_ranges' => []]);
        }

        // Rangos del pool de inventario (reservas hermanas con los mismos números)
        $poolSetIds = $this->setIdsForReserveInventoryPool((int) $reserveId, false);
        $sets = Set::forUser(auth()->user())
            ->whereIn('id', $poolSetIds)
            ->orderBy('set_number')
            ->orderBy('id')
            ->get();
        if ($sets->isEmpty()) {
            return response()->json(['success' => true, 'available_ranges' => []]);
        }

        $offsetBySet = [];
        $running = 1;
        foreach ($sets as $set) {
            $offsetBySet[$set->id] = $running;
            $running += (int) ($set->total_participations ?? 0);
        }

        $query = Participation::query()
            ->whereIn('set_id', $sets->pluck('id'))
            ->where('status', '!=', 'anulada');

        if ($sellerId) {
            $query->where('seller_id', $sellerId)->where('status', 'asignada');
        } else {
            $query->where('status', 'disponible')->whereNull('seller_id');
        }

        $numeros = $query->get()->map(function ($p) use ($offsetBySet) {
            $offset = $offsetBySet[$p->set_id] ?? 0;
            return $offset + (int) $p->participation_number;
        })->sort()->values()->toArray();

        $ranges = [];
        foreach ($numeros as $num) {
            $n = (int) $num;
            if (empty($ranges) || $n > $ranges[count($ranges) - 1][1] + 1) {
                $ranges[] = [$n, $n];
            } else {
                $ranges[count($ranges) - 1][1] = $n;
            }
        }

        return response()->json([
            'success' => true,
            'available_ranges' => $ranges,
        ]);
    }

    /**
     * Obtener participaciones de un vendedor en un sorteo
     */
    public function getParticipationsBySellerAndLottery(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $sellerId = $request->get('seller_id');
        $lotteryId = $request->get('lottery_id');

        if (! $this->currentUser()->canAccessSeller((int) $sellerId)) {
            return response()->json([
                'success' => true,
                'participations' => collect()
            ]);
        }
        
        $query = Participation::select([
                'participations.id',
                'participations.number',
                'participations.participation_code',
                'participations.sale_date',
                'participations.sale_time',
                'participations.return_date',
                'participations.return_time'
            ])
            ->join('sets', 'participations.set_id', '=', 'sets.id')
            ->join('reserves', 'sets.reserve_id', '=', 'reserves.id')
            ->where('participations.seller_id', $sellerId)
            ->where('reserves.lottery_id', $lotteryId)
            ->where(function($q) {
                $q->whereNull('participations.sale_date')
                  ->whereNull('participations.return_date');
            });

        $user = $this->currentUser();
        if (!$user->isSuperAdmin()) {
            $entityIds = $user->accessibleEntityIds();
            $sellerIds = $user->accessibleSellerIds();
            if (empty($entityIds) && empty($sellerIds)) {
                return response()->json(['success' => true, 'participations' => collect()]);
            }
            $query->where(function ($q) use ($entityIds, $sellerIds) {
                if (!empty($entityIds)) {
                    $q->whereIn('participations.entity_id', $entityIds);
                }
                if (!empty($sellerIds)) {
                    $q->orWhereIn('participations.seller_id', $sellerIds);
                }
            });
        }

        $participations = $query->get();

        return response()->json([
            'success' => true,
            'participations' => $participations
        ]);
    }

    /**
     * Validar participaciones disponibles
     * Actualizado para soportar devoluciones sin vendedor específico
     */
    public function validateParticipations(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $normalizeNumericField = static function (mixed $value): mixed {
            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed === '') {
                    return null;
                }
                if (preg_match('/^\d+$/', $trimmed) === 1) {
                    return (int) $trimmed;
                }
            }

            return $value;
        };

        $request->merge([
            'desde' => $normalizeNumericField($request->input('desde')),
            'hasta' => $normalizeNumericField($request->input('hasta')),
            'participation_id' => $normalizeNumericField($request->input('participation_id')),
        ]);

        $data = $request->validate([
            'seller_id' => 'nullable|exists:sellers,id', // Ahora es opcional
            'entity_id' => 'nullable|exists:entities,id', // Para devoluciones de entidad
            'lottery_id' => 'required|exists:lotteries,id',
            'set_id' => 'nullable|exists:sets,id', // Opcional si se envía reserve_id o referencia
            'reserve_id' => 'nullable|exists:reserves,id', // Alternativa a set_id: participaciones de toda la reserva
            'desde' => 'nullable|integer',
            'hasta' => 'nullable|integer',
            'participation_id' => 'nullable|integer', // Número de participación, no ID de base de datos
            'referencia' => 'nullable|string' // QR: referencia para resolver set + participación
        ]);

        if (!empty($data['seller_id']) && !$this->currentUser()->canAccessSeller((int) $data['seller_id'])) {
            return response()->json([
                'success' => true,
                'participations' => collect()
            ]);
        }

        if (! empty($data['entity_id']) && (! $this->currentUser()->canAccessEntity((int) $data['entity_id'])
            || ! $this->currentUser()->canManageEntityDevolutions((int) $data['entity_id']))) {
            return response()->json([
                'success' => true,
                'participations' => collect(),
            ]);
        }

        // Si viene referencia (QR), resolver y devolver esa participación si pertenece al sorteo/entidad
        if (!empty($data['referencia'])) {
            return $this->validateByReference(
                $data['referencia'],
                (int) ($data['entity_id'] ?? 0),
                (int) $data['lottery_id']
            );
        }

        if (empty($data['set_id']) && empty($data['reserve_id'])) {
            return response()->json(['success' => false, 'message' => 'Falta set_id, reserve_id o referencia.'], 422);
        }

        if (! empty($data['set_id'])) {
            $setForPerm = Set::forUser(auth()->user())->findOrFail($data['set_id']);
            if (! $this->currentUser()->canManageEntityDevolutions((int) $setForPerm->entity_id)) {
                return response()->json(['success' => true, 'participations' => collect()]);
            }
        }
        if (! empty($data['reserve_id'])) {
            $reserveForPerm = Reserve::forUser(auth()->user())->findOrFail($data['reserve_id']);
            if (! $this->currentUser()->canManageEntityDevolutions((int) $reserveForPerm->entity_id)) {
                return response()->json(['success' => true, 'participations' => collect()]);
            }
        }

        $query = Participation::select([
                'participations.id',
                'participations.participation_number as number',
                'participations.participation_code',
                'participations.set_id',
                'sets.set_name'
            ])
            ->join('sets', 'participations.set_id', '=', 'sets.id')
            ->join('reserves', 'sets.reserve_id', '=', 'reserves.id')
            ->where('reserves.lottery_id', $data['lottery_id']);

        if (!empty($data['set_id'])) {
            $query->where('participations.set_id', $data['set_id']);
        } else {
            // Pool de inventario: misma reserva + hermanas con los mismos números jugados
            $query->whereIn('reserves.id', $this->siblingReserveIdsForDevolutionPool((int) $data['reserve_id']));
        }

        // Filtro de acceso (mismo criterio que Participation::forUser, con columnas calificadas para evitar ambigüedad con sets.entity_id)
        $user = $this->currentUser();
        if (!$user->isSuperAdmin()) {
            $entityIds = $user->accessibleEntityIds();
            $sellerIds = $user->accessibleSellerIds();
            if (empty($entityIds) && empty($sellerIds)) {
                return response()->json(['success' => true, 'participations' => collect()]);
            }
            $query->where(function ($q) use ($entityIds, $sellerIds) {
                if (!empty($entityIds)) {
                    $q->whereIn('participations.entity_id', $entityIds);
                }
                if (!empty($sellerIds)) {
                    $q->orWhereIn('participations.seller_id', $sellerIds);
                }
            });
        }

        // Solo se pueden devolver participaciones asignadas o disponibles (nunca vendidas ni pagadas)
        $returnableStatuses = Participation::returnableDevolutionStatuses();
        $sellerIdFilter = ! empty($data['seller_id']) ? (int) $data['seller_id'] : null;
        if ($sellerIdFilter) {
            $query->where('participations.seller_id', $sellerIdFilter)
                  ->whereIn('participations.status', $returnableStatuses);
        } else {
            $query->whereIn('participations.status', $returnableStatuses);
            // Entidad→admin / anulación: solo físicas seleccionables.
            // Por reserva, el nº 6–35 del físico y el 1–13 del digital se solapan: sin este filtro
            // el rango metía también códigos 1D/. Las digitales no vendidas van al auto-return.
            $query->whereRaw("(participations.participation_code IS NULL OR participations.participation_code NOT LIKE '1D/%')");
        }

        // EXCLUIR ANULADAS
        $query->where('participations.status', '!=', 'anulada');

        // Filtrar por rango
        $skippedCodes = [];
        $soldCodes = [];
        $warningMessage = null;
        if (isset($data['desde']) && isset($data['hasta'])) {
            $nonReturnableQuery = Participation::forUser(auth()->user())
                ->join('sets', 'participations.set_id', '=', 'sets.id')
                ->join('reserves', 'sets.reserve_id', '=', 'reserves.id')
                ->where('participations.entity_id', $data['entity_id'])
                ->where('reserves.lottery_id', $data['lottery_id'])
                ->whereBetween('participations.participation_number', [$data['desde'], $data['hasta']])
                ->whereNotIn('participations.status', Participation::returnableDevolutionStatuses())
                ->whereRaw("(participations.participation_code IS NULL OR participations.participation_code NOT LIKE '1D/%')")
                ->select('participations.participation_number', 'participations.participation_code', 'participations.status');

            if (! empty($data['set_id'])) {
                $nonReturnableQuery->where('participations.set_id', $data['set_id']);
            } elseif (! empty($data['reserve_id'])) {
                $nonReturnableQuery->where('sets.reserve_id', $data['reserve_id']);
            }
            if (! empty($data['seller_id'])) {
                $nonReturnableQuery->where('participations.seller_id', $data['seller_id']);
            }

            $nonReturnable = $nonReturnableQuery->orderBy('participations.participation_number')->get();
            foreach ($nonReturnable as $nr) {
                $code = $nr->participation_code ?: (string) $nr->participation_number;
                $skippedCodes[] = $code;
                if (in_array($nr->status, ['vendida', 'pagada', 'reserva_venta_digital'], true)) {
                    $soldCodes[] = $code;
                }
            }

            $query->whereBetween('participations.participation_number', [$data['desde'], $data['hasta']]);
        }

        // Filtrar por participación específica (por número de participación, no por ID)
        if (isset($data['participation_id'])) {
            $query->where('participations.participation_number', $data['participation_id']);
        }

        $participations = $query->get();

        if (isset($data['desde']) && isset($data['hasta']) && $skippedCodes !== []) {
            $soldList = $soldCodes !== [] ? $soldCodes : $skippedCodes;
            $reason = $soldCodes !== [] ? 'figuran como vendidas' : 'ya no están disponibles para devolución';
            $warningMessage = 'Aviso: las participaciones '.implode(', ', $soldList)." no se devolverán porque {$reason}. Se añadirán las {$participations->count()} restantes.";
        }

        return response()->json([
            'success' => true,
            'participations' => $participations,
            'skipped_codes' => $skippedCodes,
            'sold_codes' => $soldCodes,
            'warning_message' => $warningMessage,
        ]);
    }

    /**
     * Resolver referencia (QR) y validar participación para devolución en contexto entity/lottery.
     */
    private function validateByReference(string $referencia, int $entityId, int $lotteryId)
    {
        $found = $this->findSetAndParticipationByReference($referencia);
        if (! $found) {
            return response()->json([
                'success' => false,
                'message' => 'No se encuentra ninguna participación con esa referencia.',
                'participations' => [],
            ], 404);
        }
        $set = $found['set'];
        $participationNumber = $found['participation_number'];

        if (! $this->currentUser()->canManageEntityDevolutions((int) $set->entity_id)) {
            return response()->json([
                'success' => false,
                'message' => 'No tiene permiso para validar devoluciones en esta entidad.',
                'participations' => [],
            ], 403);
        }

        if ($entityId && $set->entity_id != $entityId) {
            return response()->json([
                'success' => false,
                'message' => 'La participación no pertenece a la entidad seleccionada.',
                'participations' => []
            ], 422);
        }
        $reserve = $set->reserve ?? $set->reserve()->first();
        if (!$reserve || $reserve->lottery_id != $lotteryId) {
            return response()->json([
                'success' => false,
                'message' => 'La participación no pertenece al sorteo seleccionado.',
                'participations' => []
            ], 422);
        }

        $participation = Participation::forUser(auth()->user())
            ->where('set_id', $set->id)
            ->where('participation_number', $participationNumber)
            ->whereIn('status', Participation::returnableDevolutionStatuses())
            ->where('status', '!=', 'anulada')
            ->first();

        if ($participation && str_starts_with((string) $participation->participation_code, '1D/')) {
            return response()->json([
                'success' => false,
                'message' => 'Las participaciones digitales no se seleccionan a mano: las no vendidas se auto-devuelven al liquidar (no en devolución parcial); las vendidas van a la liquidación.',
                'participations' => [],
            ], 422);
        }

        if (! $participation) {
            $blocked = Participation::forUser(auth()->user())
                ->where('set_id', $set->id)
                ->where('participation_number', $participationNumber)
                ->whereIn('status', ['vendida', 'pagada', 'reserva_venta_digital'])
                ->exists();

            return response()->json([
                'success' => false,
                'message' => $blocked
                    ? 'No se pueden devolver participaciones ya vendidas o pagadas.'
                    : 'Esa participación no está disponible para devolución.',
                'participations' => [],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'participations' => [[
                'id' => $participation->id,
                'number' => $participation->participation_number,
                'participation_code' => $participation->display_participation_code,
                'set_id' => $set->id,
                'set_name' => $set->set_name ?? $set->name ?? 'Set ' . $set->set_number,
            ]]
        ]);
    }

    private function findSetAndParticipationByReference(string $referencia): ?array
    {
        $set = Set::forUser(auth()->user())->whereNotNull('tickets')->get()->first(function ($s) use ($referencia) {
            if (!is_array($s->tickets)) {
                return false;
            }
            foreach ($s->tickets as $ticket) {
                if (isset($ticket['r']) && $ticket['r'] == $referencia) {
                    return true;
                }
            }
            return false;
        });
        if (!$set) {
            return null;
        }
        $participationNumber = $set->participationNumberForReference($referencia);
        return $participationNumber !== null ? ['set' => $set, 'participation_number' => $participationNumber] : null;
    }

    /**
     * Obtener resumen de liquidación para los sets seleccionados
     */
    public function getLiquidationSummary(Request $request)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $entityId = $request->get('entity_id');
        $lotteryId = $request->get('lottery_id');
        $setId = $request->get('set_id');
        $reserveId = $request->get('reserve_id');
        $selectedParticipations = $request->get('participations', []);
        $selectedParticipations = is_array($selectedParticipations) ? $selectedParticipations : array_filter([$selectedParticipations]);
        $tipoDevolucion = $request->get('tipo_devolucion');
        $sellerId = $request->get('seller_id');
        // Respetar siempre el tipo de devolución elegido (no forzar vendedor si es entidad→admin)

        if ($entityId && (! $this->currentUser()->canAccessEntity((int) $entityId)
            || ! $this->currentUser()->canViewDevolutionForEntity((int) $entityId))) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para consultar esta entidad',
            ], 403);
        }

        Log::info('=== LIQUIDATION SUMMARY REQUEST ===');
        Log::info('Entity ID:', [$entityId]);
        Log::info('Lottery ID:', [$lotteryId]);
        Log::info('Set ID:', [$setId]);
        Log::info('Reserve ID:', [$reserveId]);
        Log::info('Selected Participations:', $selectedParticipations);

        // Sin participaciones seleccionadas pero con reserve_id: resumen del pool de inventario (hermanas incluidas)
        if (empty($selectedParticipations) && $reserveId) {
            $reserve = Reserve::forUser(auth()->user())->find($reserveId);
            if (! $reserve || $reserve->lottery_id != $lotteryId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reserva no encontrada o no coincide con el sorteo',
                ], 404);
            }
            if (! $this->currentUser()->canViewDevolutionForEntity((int) $reserve->entity_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes permisos para consultar liquidación de esta reserva.',
                ], 403);
            }
            $setIds = $this->setIdsForReserveInventoryPool((int) $reserveId);

            if (empty($setIds)) {
                return response()->json([
                    'success' => true,
                    'summary' => $this->appendSpecialPrizeSummaryFields([
                        'total_participations' => 0,
                        'total_fisicas' => 0,
                        'total_digitales' => 0,
                        'ventas_registradas' => 0,
                        'sold_participations' => 0,
                        'returned_participations' => 0,
                        'available_participations' => 0,
                        'total_liquidation' => 0,
                        'registered_payments' => 0,
                        'total_to_pay' => 0,
                        'sets_info' => [],
                    ], $tipoDevolucion, (int) $lotteryId, []),
                ]);
            }
            $baseQuery = Participation::forUser(auth()->user())
                ->whereIn('set_id', $setIds)
                ->where('status', '!=', 'anulada');
            if ($tipoDevolucion === 'vendedor' && $sellerId) {
                $baseQuery->where('seller_id', $sellerId);
            }
            $totalInReserve = (clone $baseQuery)->count();
            $totalFisicas = (clone $baseQuery)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->count();
            $totalDigitales = (clone $baseQuery)->whereRaw("participation_code LIKE '1D/%'")->count();
            $ventasRegistradas = (clone $baseQuery)->sold()->count();
            $digitalesVendidasCount = (clone $baseQuery)->sold()->whereRaw("participation_code LIKE '1D/%'")->count();
            $fisicasVendidasCount = max(0, $ventasRegistradas - $digitalesVendidasCount);
            $devueltas = (clone $baseQuery)->where('status', 'devuelta')->count();
            $disponibles = (clone $baseQuery)->whereIn('status', ['disponible', 'asignada'])->count();
            // Disponibles para devolver (excluye vendida, devuelta, anulada): desglose físicas/digitales
            $queryDisponibles = Participation::forUser(auth()->user())
                ->whereIn('set_id', $setIds)
                ->whereIn('status', ['disponible', 'asignada'])
                ->where('status', '!=', 'anulada');
            if ($tipoDevolucion === 'vendedor' && $sellerId) {
                $queryDisponibles->where('seller_id', $sellerId);
            }
            $disponiblesFisicas = (clone $queryDisponibles)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->count();
            $disponiblesDigitales = (clone $queryDisponibles)->whereRaw("participation_code LIKE '1D/%'")->count();

            $sellerSummary = null;
            if ($tipoDevolucion === 'vendedor' && $sellerId) {
                $physicalBaseSeller = (clone $baseQuery)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')");
                $vendidasFisicasSeller = (clone $physicalBaseSeller)->sold()->count();
                $anuladasFisicasSeller = (clone $physicalBaseSeller)->where('status', 'anulada')->count();
                $devueltasFisicasPrevias = DevolutionDetail::query()
                    ->join('devolutions', 'devolutions.id', '=', 'devolution_details.devolution_id')
                    ->join('participations', 'participations.id', '=', 'devolution_details.participation_id')
                    ->where('devolutions.entity_id', $entityId)
                    ->where('devolutions.lottery_id', $lotteryId)
                    ->where('devolutions.seller_id', $sellerId)
                    ->whereIn('devolution_details.action', ['devolver', 'devolver_vendedor'])
                    ->whereRaw("(participations.participation_code IS NULL OR participations.participation_code NOT LIKE '1D/%')")
                    ->count();
                $lotteryObj = Lottery::find($lotteryId, ['id', 'name']);
                $reserveObj = Reserve::find($reserveId, ['id', 'reservation_numbers']);
                $numsArr = is_array($reserveObj?->reservation_numbers)
                    ? array_values(array_filter($reserveObj->reservation_numbers, fn ($n) => trim((string) $n) !== ''))
                    : [];
                $sellerSummary = [
                    'lottery_name' => $lotteryObj?->name ?? '—',
                    'numero_label' => ! empty($numsArr) ? implode(' · ', $numsArr) : '—',
                    'entregadas' => $totalFisicas + $devueltasFisicasPrevias,
                    'vendidas' => $vendidasFisicasSeller,
                    'disponibles' => $disponiblesFisicas,
                    'devueltas' => $devueltasFisicasPrevias,
                    'anuladas' => $anuladasFisicasSeller,
                ];
            }

            $entitySummary = null;
            if ($tipoDevolucion !== 'vendedor') {
                $entityObj = Entity::find($entityId, ['id', 'name']);
                $lotteryObj = Lottery::find($lotteryId, ['id', 'name']);
                $reserveObj = Reserve::find($reserveId, ['id', 'reservation_numbers']);
                $numsArr = is_array($reserveObj?->reservation_numbers)
                    ? array_values(array_filter($reserveObj->reservation_numbers, fn ($n) => trim((string) $n) !== ''))
                    : [];
                $physicalBaseEntity = (clone $baseQuery)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')");
                $generadasFisicas = (clone $physicalBaseEntity)->count();
                $vendidasFisicasEntity = (clone $physicalBaseEntity)->sold()->count();
                $devueltasFisicasEntity = (clone $physicalBaseEntity)->where('status', 'devuelta')->count();
                $anuladasFisicasEntity = (clone $physicalBaseEntity)->where('status', 'anulada')->count();
                $disponiblesFisicasEntity = (clone $physicalBaseEntity)
                    ->whereNotIn('status', ['vendida', 'pagada', 'devuelta', 'anulada'])
                    ->count();
                $entitySummary = [
                    'entity_name' => $entityObj?->name ?? '—',
                    'lottery_name' => $lotteryObj?->name ?? '—',
                    'numero_label' => ! empty($numsArr) ? implode(' · ', $numsArr) : '—',
                    'entregadas' => $generadasFisicas,
                    'vendidas' => $vendidasFisicasEntity,
                    'disponibles' => $disponiblesFisicasEntity,
                    'devueltas' => $devueltasFisicasEntity,
                    'anuladas' => $anuladasFisicasEntity,
                    'total_digitales' => $totalDigitales,
                    'digitales_vendidas' => $digitalesVendidasCount,
                    'digitales_disponibles' => $disponiblesDigitales,
                ];
            }

            // Liquidar sin devolver: importe = físicas no devueltas + digitales vendidas × precio por set
            $totalLiquidationReserve = 0.0;
            $playedExactReserve = 0.0;
            $donationReserve = 0.0;
            $fullDecimosReserveOverride = null;
            $numbersBreakdownReserve = [];
            $setsInReserve = Set::forUser(auth()->user())
                ->whereIn('id', $setIds)
                ->orderBy('set_number')
                ->orderBy('id')
                ->get();
            $lotteryForRound = Lottery::find((int) $lotteryId, ['id', 'ticket_price']);
            if ($tipoDevolucion !== 'vendedor') {
                $setsWithCountsReserve = [];
                foreach ($setsInReserve as $set) {
                    $fisicas = Participation::forUser(auth()->user())
                        ->where('set_id', $set->id)
                        ->where('status', '!=', 'anulada')
                        ->where('status', '!=', 'devuelta')
                        ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                        ->count();
                    $digitalesVendidas = Participation::forUser(auth()->user())
                        ->where('set_id', $set->id)
                        ->sold()
                        ->whereRaw("participation_code LIKE '1D/%'")
                        ->count();
                    $count = $fisicas + $digitalesVendidas;
                    $donationReserve += $count * (float) ($set->donation_amount ?? 0);
                    $setsWithCountsReserve[] = ['set' => $set, 'count' => $count];
                }
                $perNumReserve = self::calculatePerNumberLiquidation($setsWithCountsReserve, $lotteryForRound);
                $totalLiquidationReserve = $perNumReserve['total_liquidation'];
                $playedExactReserve = $perNumReserve['played_exact'];
                $fullDecimosReserveOverride = $perNumReserve['full_decimos_count'];
                $numbersBreakdownReserve = $perNumReserve['numbers_breakdown'];
            } else if ($sellerId) {
                // Vendedor: TODAS las participaciones del vendedor (disponible+asignada+vendida) × PVP (jugado+donación)
                foreach ($setsInReserve as $set) {
                    $q = Participation::forUser(auth()->user())
                        ->where('set_id', $set->id)
                        ->where('seller_id', $sellerId)
                        ->where('status', '!=', 'anulada');
                    $count = $q->count();
                    $price = self::pricePerParticipationSet($set);
                    $totalLiquidationReserve += $count * $price;
                    $playedExactReserve += $count * (float) ($set->played_amount ?? 0);
                    $donationReserve += $count * (float) ($set->donation_amount ?? 0);
                }
            }

            $summaryCounts = $tipoDevolucion !== 'vendedor'
                ? $this->buildAdministrationSummaryParticipationCounts($baseQuery, [], $devueltas)
                : [
                    'returned_participations' => $devueltas,
                    'available_participations' => $disponibles,
                    'returned_digitales_auto' => 0,
                    'returned_fisicas_manual' => 0,
                ];

            $lotteryInfoObj = Lottery::find($lotteryId, ['id', 'name', 'draw_date', 'image']);
            $reserveInfoObj = Reserve::find($reserveId, ['id', 'reservation_numbers']);
            $firstSetInfo = $setsInReserve->first();
            $numsInfo = is_array($reserveInfoObj?->reservation_numbers)
                ? array_values(array_filter($reserveInfoObj->reservation_numbers, fn ($n) => trim((string) $n) !== ''))
                : [];
            $designSnapshot = \App\Models\DesignFormat::whereIn('set_id', $setIds)
                ->whereNotNull('snapshot_path')
                ->value('snapshot_path');
            $partImageUrl = $designSnapshot
                ? url('storage/'.ltrim((string) $designSnapshot, '/'))
                : ($lotteryInfoObj?->imageUrl() ?: url('icons_/participaciones.svg'));
            $participationInfo = [
                'image_url' => $partImageUrl,
                'numero_label' => ! empty($numsInfo) ? implode(' · ', $numsInfo) : '—',
                'lottery_name' => $lotteryInfoObj?->name ?? '—',
                'draw_date' => $lotteryInfoObj?->draw_date ? Carbon::parse($lotteryInfoObj->draw_date)->format('d/m/Y') : '—',
                'played_amount' => round((float) ($firstSetInfo->played_amount ?? 0), 2),
                'donation_amount' => round((float) ($firstSetInfo->donation_amount ?? 0), 2),
            ];

            $paymentFieldsReserve = $tipoDevolucion === 'vendedor'
                ? $this->sellerLiquidationPaymentFields(
                    $tipoDevolucion,
                    $sellerId,
                    $lotteryId,
                    (float) $totalLiquidationReserve,
                    [],
                    true,
                    $reserveId ? $this->reserveIdsForInventoryPool((int) $reserveId) : null
                )
                : (function () use ($entityId, $lotteryId, $reserveId, $totalLiquidationReserve) {
                    $reserveIdsPool = $this->reserveIdsForInventoryPool((int) $reserveId);
                    $paid = $this->entityAdministrationNetPaid((int) $entityId, (int) $lotteryId, $reserveIdsPool);

                    return [
                        'registered_payments' => $paid,
                        'total_to_pay' => max(0, round((float) $totalLiquidationReserve - $paid, 2)),
                        'refund_to_seller' => 0.0,
                    ];
                })();

            return response()->json([
                'success' => true,
                'summary' => $this->appendSpecialPrizeSummaryFields(array_merge([
                    'total_participations' => $totalInReserve,
                    'total_fisicas' => $totalFisicas,
                    'total_digitales' => $totalDigitales,
                    'available_to_return' => $disponibles,
                    'available_to_return_fisicas' => $disponiblesFisicas,
                    'available_to_return_digitales' => $disponiblesDigitales,
                    'ventas_registradas' => $ventasRegistradas,
                    'fisicas_vendidas' => $fisicasVendidasCount,
                    'digitales_vendidas' => $digitalesVendidasCount,
                    'sold_participations' => $ventasRegistradas,
                    'returned_participations' => $summaryCounts['returned_participations'],
                    'returned_digitales_auto' => $summaryCounts['returned_digitales_auto'],
                    'returned_fisicas_manual' => $summaryCounts['returned_fisicas_manual'],
                    'available_participations' => $summaryCounts['available_participations'],
                    'available_participations_list' => $summaryCounts['available_participations_list'] ?? [],
                    'seller_summary' => $sellerSummary,
                    'entity_summary' => $entitySummary,
                    'participation_info' => $participationInfo,
                    'total_liquidation' => $totalLiquidationReserve,
                    'sets_info' => [],
                ], $paymentFieldsReserve, self::buildEconomicBreakdownFields(
                    $playedExactReserve,
                    $donationReserve,
                    (float) $totalLiquidationReserve,
                    (float) ($paymentFieldsReserve['registered_payments'] ?? 0),
                    $lotteryForRound,
                    $tipoDevolucion,
                    $fullDecimosReserveOverride,
                    $numbersBreakdownReserve
                )), $tipoDevolucion, (int) $lotteryId, $setIds),
            ]);
        }

        // Sin participaciones seleccionadas pero con set_id: resumen del set (liquidar sin devolver nada)
        if (empty($selectedParticipations) && $setId) {
            Log::info('No participations selected but set provided, returning set breakdown for liquidar sin devolver');
            
            $set = Set::forUser(auth()->user())->find($setId);
            if (!$set) {
                Log::warning("Set not found: $setId");
                return response()->json([
                    'success' => false,
                    'message' => 'Set no encontrado'
                ], 404);
            }

            $baseQuery = Participation::forUser(auth()->user())
                ->where('set_id', $setId)
                ->where('status', '!=', 'anulada');
            if ($tipoDevolucion === 'vendedor' && $sellerId) {
                $baseQuery->where('seller_id', $sellerId);
            }

            $totalInSet = (clone $baseQuery)->count();
            $ventasRegistradas = (clone $baseQuery)->sold()->count();
            $digitalesVendidasCount = (clone $baseQuery)->sold()->whereRaw("participation_code LIKE '1D/%'")->count();
            $fisicasVendidasCount = max(0, $ventasRegistradas - $digitalesVendidasCount);
            $devueltas = (clone $baseQuery)->where('status', 'devuelta')->count();
            $disponibles = (clone $baseQuery)->whereIn('status', ['disponible', 'asignada'])->count();

            $pricePerParticipation = self::liquidationUnitPrice($set, $tipoDevolucion);
            if ($tipoDevolucion === 'vendedor' && $sellerId) {
                $toLiquidate = $totalInSet;
            } else {
                // Entidad→admin: físicas no devueltas + digitales SOLO vendidas (digitales disponibles = devueltas, no cuentan)
                $fisicasNoDevueltas = (clone $baseQuery)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->where('status', '!=', 'devuelta')->count();
                $digitalesVendidas = Participation::forUser(auth()->user())->where('set_id', $setId)->sold()->whereRaw("participation_code LIKE '1D/%'")->count();
                $toLiquidate = $fisicasNoDevueltas + $digitalesVendidas;
            }
            $totalLiquidation = $toLiquidate * $pricePerParticipation;
            $playedExactSet = $toLiquidate * (float) ($set->played_amount ?? 0);
            $donationSet = $toLiquidate * (float) ($set->donation_amount ?? 0);
            $lotteryForSet = Lottery::find((int) $lotteryId, ['id', 'ticket_price']);
            $fullDecimosSetOverride = null;
            $numbersBreakdownSet = [];
            if ($tipoDevolucion !== 'vendedor') {
                $perNumSet = self::calculatePerNumberLiquidation([['set' => $set, 'count' => $toLiquidate]], $lotteryForSet);
                $totalLiquidation = $perNumSet['total_liquidation'];
                $playedExactSet = $perNumSet['played_exact'];
                $fullDecimosSetOverride = $perNumSet['full_decimos_count'];
                $numbersBreakdownSet = $perNumSet['numbers_breakdown'];
            }

            $summaryCounts = $tipoDevolucion !== 'vendedor'
                ? $this->buildAdministrationSummaryParticipationCounts($baseQuery, [], $devueltas)
                : [
                    'returned_participations' => $devueltas,
                    'available_participations' => $disponibles,
                    'returned_digitales_auto' => 0,
                    'returned_fisicas_manual' => 0,
                ];

            $paymentFieldsSet = $this->sellerLiquidationPaymentFields(
                $tipoDevolucion,
                $sellerId,
                $lotteryId,
                (float) $totalLiquidation,
                [],
                $tipoDevolucion === 'vendedor'
            );

            return response()->json([
                'success' => true,
                'summary' => $this->appendSpecialPrizeSummaryFields(array_merge([
                    'total_participations' => $totalInSet,
                    'ventas_registradas' => $ventasRegistradas,
                    'fisicas_vendidas' => $fisicasVendidasCount,
                    'digitales_vendidas' => $digitalesVendidasCount,
                    'sold_participations' => $ventasRegistradas,
                    'returned_participations' => $summaryCounts['returned_participations'],
                    'returned_digitales_auto' => $summaryCounts['returned_digitales_auto'],
                    'returned_fisicas_manual' => $summaryCounts['returned_fisicas_manual'],
                    'available_participations' => $summaryCounts['available_participations'],
                    'available_participations_list' => $summaryCounts['available_participations_list'] ?? [],
                    'total_liquidation' => $totalLiquidation,
                    'sets_info' => [[
                        'set_id' => $setId,
                        'set_name' => $set->set_name,
                        'total_participations' => $totalInSet,
                        'sold_participations' => $ventasRegistradas,
                        'returned_participations' => $summaryCounts['returned_participations'],
                        'available_participations' => $summaryCounts['available_participations'],
                    'available_participations_list' => $summaryCounts['available_participations_list'] ?? [],
                        'price_per_participation' => $pricePerParticipation,
                        'liquidation' => $totalLiquidation
                    ]]
                ], $paymentFieldsSet, self::buildEconomicBreakdownFields(
                    $playedExactSet,
                    $donationSet,
                    (float) $totalLiquidation,
                    (float) ($paymentFieldsSet['registered_payments'] ?? 0),
                    $lotteryForSet,
                    $tipoDevolucion,
                    $fullDecimosSetOverride,
                    $numbersBreakdownSet
                )), $tipoDevolucion, (int) $lotteryId, [(int) $setId]),
            ]);
        }

        if (empty($selectedParticipations)) {
            Log::info('No participations and no set selected, returning empty summary');
            return response()->json([
                'success' => true,
                'summary' => $this->appendSpecialPrizeSummaryFields([
                    'total_participations' => 0,
                    'sold_participations' => 0,
                    'returned_participations' => 0,
                    'available_participations' => 0,
                    'total_liquidation' => 0,
                    'registered_payments' => 0,
                    'total_to_pay' => 0,
                    'sets_info' => [],
                ], $tipoDevolucion, (int) $lotteryId, []),
            ]);
        }

        // Con reserve_id y participaciones seleccionadas: totales del pool de inventario; liquidación por las seleccionadas
        if ($reserveId) {
            $reserve = Reserve::forUser(auth()->user())->find($reserveId);
            if ($reserve && $reserve->lottery_id == $lotteryId) {
                $setIdsReserve = $this->setIdsForReserveInventoryPool((int) $reserveId);
                if (!empty($setIdsReserve)) {
                    $baseQueryReserve = Participation::forUser(auth()->user())
                        ->whereIn('set_id', $setIdsReserve)
                        ->where('status', '!=', 'anulada');
                    if ($tipoDevolucion === 'vendedor' && $sellerId) {
                        $baseQueryReserve->where('seller_id', $sellerId);
                    }
                    $totalInReserve = (clone $baseQueryReserve)->count();
                    $totalFisicas = (clone $baseQueryReserve)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")->count();
                    $totalDigitales = (clone $baseQueryReserve)->whereRaw("participation_code LIKE '1D/%'")->count();
                    $ventasRegistradas = (clone $baseQueryReserve)->sold()->count();
                    $digitalesVendidasCount = (clone $baseQueryReserve)->sold()->whereRaw("participation_code LIKE '1D/%'")->count();
                    $fisicasVendidasCount = max(0, $ventasRegistradas - $digitalesVendidasCount);
                    $devueltas = (clone $baseQueryReserve)->where('status', 'devuelta')->count();
                    $disponibles = (clone $baseQueryReserve)->whereIn('status', ['disponible', 'asignada'])->count();

                    $participations = Participation::forUser(auth()->user())
                        ->whereIn('id', $selectedParticipations)
                        ->where('status', '!=', 'anulada')
                        ->get();
                    $setIdsFromSelected = $participations->pluck('set_id')->unique()->toArray();
                    $totalLiquidation = 0.0;
                    $playedExactOp = 0.0;
                    $donationOp = 0.0;
                    $totalReturnedThisOp = 0;
                    $totalRemainingWithSeller = 0;
                    $idsToReturn = $participations->pluck('id')->toArray();
                    $adminSetsWithCountsOp = [];
                    // Entidad→admin: iterar TODOS los sets de la reserva; liquidar solo FÍSICAS no devueltas × total_participation_amount
                    $setsToIterate = ($tipoDevolucion !== 'vendedor')
                        ? $setIdsReserve
                        : array_values(array_intersect($setIdsFromSelected, $setIdsReserve));
                    foreach ($setsToIterate as $sid) {
                        $set = Set::forUser(auth()->user())->find($sid);
                        if (!$set || !in_array($sid, $setIdsReserve)) {
                            continue;
                        }
                        $price = self::liquidationUnitPrice($set, $tipoDevolucion);
                        $returnedInSet = $participations->where('set_id', $sid)->count();
                        if ($tipoDevolucion === 'vendedor' && $sellerId) {
                            $totalSellerInSet = Participation::forUser(auth()->user())
                                ->where('set_id', $sid)
                                ->where('seller_id', $sellerId)
                                ->where('status', '!=', 'anulada')
                                ->count();
                            $remainingWithSeller = max(0, $totalSellerInSet - $returnedInSet);
                            $totalLiquidation += $remainingWithSeller * $price;
                            $playedExactOp += $remainingWithSeller * (float) ($set->played_amount ?? 0);
                            $donationOp += $remainingWithSeller * (float) ($set->donation_amount ?? 0);
                            $totalRemainingWithSeller += $remainingWithSeller;
                        } else {
                            // Físicas: las que quedan (no devueltas en esta operación). Digitales: SOLO las vendidas (precio según LOTTERY_DONATION_RECIPIENT)
                            $fisicasInSet = Participation::forUser(auth()->user())
                                ->where('set_id', $sid)
                                ->where('status', '!=', 'anulada')
                                ->where('status', '!=', 'devuelta')
                                ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                                ->count();
                            $returnedFisicasInSet = $participations
                                ->where('set_id', $sid)
                                ->filter(fn ($p) => $p->participation_code === null || !str_starts_with((string) $p->participation_code, '1D/'))
                                ->count();
                            $toLiquidateFisicas = max(0, $fisicasInSet - $returnedFisicasInSet);
                            $digitalesVendidasInSet = Participation::forUser(auth()->user())
                                ->where('set_id', $sid)
                                ->sold()
                                ->whereRaw("participation_code LIKE '1D/%'")
                                ->count();
                            $qtyOp = $toLiquidateFisicas + $digitalesVendidasInSet;
                            $totalLiquidation += $qtyOp * $price;
                            $playedExactOp += $qtyOp * (float) ($set->played_amount ?? 0);
                            $donationOp += $qtyOp * (float) ($set->donation_amount ?? 0);
                            $adminSetsWithCountsOp[] = ['set' => $set, 'count' => $qtyOp];
                        }
                        $totalReturnedThisOp += $returnedInSet;
                    }
                    $lotteryForOp = Lottery::find((int) $lotteryId, ['id', 'ticket_price']);
                    $fullDecimosOpOverride = null;
                    $numbersBreakdownOp = [];
                    if ($tipoDevolucion !== 'vendedor') {
                        if ($adminSetsWithCountsOp !== []) {
                            $perNumOp = self::calculatePerNumberLiquidation($adminSetsWithCountsOp, $lotteryForOp);
                            $totalLiquidation = $perNumOp['total_liquidation'];
                            $playedExactOp = $perNumOp['played_exact'];
                            $fullDecimosOpOverride = $perNumOp['full_decimos_count'];
                            $numbersBreakdownOp = $perNumOp['numbers_breakdown'];
                        } else {
                            $totalLiquidation = self::roundUpToDecimo($totalLiquidation, $lotteryForOp);
                        }
                    }

                    if ($tipoDevolucion !== 'vendedor') {
                        $summaryCounts = $this->buildAdministrationSummaryParticipationCounts(
                            $baseQueryReserve,
                            $participations,
                            $devueltas
                        );
                    } else {
                        $summaryCounts = [
                            'returned_participations' => $totalReturnedThisOp,
                            'available_participations' => max(0, $disponibles - $totalReturnedThisOp),
                            'returned_digitales_auto' => 0,
                            'returned_fisicas_manual' => $totalReturnedThisOp,
                        ];
                    }
                    $paymentFieldsOp = $tipoDevolucion === 'vendedor'
                        ? $this->sellerLiquidationPaymentFields(
                            $tipoDevolucion,
                            $sellerId,
                            $lotteryId,
                            (float) $totalLiquidation,
                            $idsToReturn,
                            true,
                            $reserveId ? $this->reserveIdsForInventoryPool((int) $reserveId) : null
                        )
                        : (function () use ($entityId, $lotteryId, $reserveId, $totalLiquidation) {
                            $reserveIdsPool = $this->reserveIdsForInventoryPool((int) $reserveId);
                            $paid = $this->entityAdministrationNetPaid((int) $entityId, (int) $lotteryId, $reserveIdsPool);

                            return [
                                'registered_payments' => $paid,
                                'total_to_pay' => max(0, round((float) $totalLiquidation - $paid, 2)),
                                'refund_to_seller' => 0.0,
                            ];
                        })();

                    return response()->json([
                        'success' => true,
                        'summary' => $this->appendSpecialPrizeSummaryFields(array_merge([
                            'total_participations' => $totalInReserve,
                            'total_fisicas' => $totalFisicas,
                            'total_digitales' => $totalDigitales,
                            'ventas_registradas' => $ventasRegistradas,
                            'fisicas_vendidas' => $fisicasVendidasCount,
                            'digitales_vendidas' => $digitalesVendidasCount,
                            'sold_participations' => $ventasRegistradas,
                            'returned_participations' => $summaryCounts['returned_participations'],
                            'returned_digitales_auto' => $summaryCounts['returned_digitales_auto'],
                            'returned_fisicas_manual' => $summaryCounts['returned_fisicas_manual'],
                            'available_participations' => $summaryCounts['available_participations'],
                            'available_participations_list' => $summaryCounts['available_participations_list'] ?? [],
                            'total_liquidation' => $totalLiquidation,
                            'sets_info' => [],
                        ], $paymentFieldsOp, self::buildEconomicBreakdownFields(
                            $playedExactOp,
                            $donationOp,
                            (float) $totalLiquidation,
                            (float) ($paymentFieldsOp['registered_payments'] ?? 0),
                            $lotteryForOp,
                            $tipoDevolucion,
                            $fullDecimosOpOverride,
                            $numbersBreakdownOp
                        )), $tipoDevolucion, (int) $lotteryId, $setIdsReserve),
                    ]);
                }
            }
        }

        // Obtener las participaciones seleccionadas (EXCLUIR ANULADAS)
        $participations = Participation::forUser(auth()->user())
            ->whereIn('id', $selectedParticipations)
            ->where('status', '!=', 'anulada')
            ->get();
        Log::info('Found participations (excluding cancelled):', $participations->toArray());
        
        $setIds = $participations->pluck('set_id')->unique()->toArray();
        Log::info('Unique set IDs:', $setIds);

        $setsInfo = [];
        $totalParticipations = 0;
        $totalSold = 0;
        $totalReturned = 0;
        $totalLiquidation = 0;
        $playedExactFallback = 0.0;
        $donationFallback = 0.0;
        $adminSetsWithCountsFallback = [];
        $totalSellerParticipations = 0;   // solo para vendedor: total asignadas al vendedor en el set
        $totalRemainingWithSeller = 0;     // solo para vendedor: las que quedan a liquidar

        foreach ($setIds as $setId) {
            $set = Set::forUser(auth()->user())->find($setId);
            if (!$set) {
                Log::warning("Set not found: $setId");
                continue;
            }

            Log::info("Processing set: $setId - " . $set->set_name);

            // Participaciones del set que se van a devolver (las seleccionadas por el usuario)
            $returnedInSet = $participations->where('set_id', $setId)->count();

            // Total real del set: todas las participaciones del set (cualquier estado salvo anulada)
            $totalInSet = Participation::forUser(auth()->user())
                ->where('set_id', $setId)
                ->where('status', '!=', 'anulada')
                ->count();

            // Participaciones en pool para esta liquidación: solo disponible + asignada (las que se pueden devolver o liquidar)
            $allInSet = Participation::forUser(auth()->user())
                ->where('set_id', $setId)
                ->whereIn('status', ['disponible', 'asignada'])
                ->where('status', '!=', 'anulada')
                ->count();

            // No devolver más de las que hay en el pool (evitar ventas registradas negativas)
            $returnedInSet = min($returnedInSet, $allInSet);

            $pricePerParticipation = self::liquidationUnitPrice($set, $tipoDevolucion);

            $totalSellerInSet = $totalInSet;
            if ($tipoDevolucion === 'vendedor' && $sellerId) {
                $totalSellerInSet = Participation::forUser(auth()->user())
                    ->where('set_id', $setId)
                    ->where('seller_id', $sellerId)
                    ->where('status', '!=', 'anulada')
                    ->count();
                $remainingWithSeller = max(0, $totalSellerInSet - $returnedInSet);
                $setLiquidation = $remainingWithSeller * $pricePerParticipation;
                $playedExactFallback += $remainingWithSeller * (float) ($set->played_amount ?? 0);
                $donationFallback += $remainingWithSeller * (float) ($set->donation_amount ?? 0);
                $soldInSet = $remainingWithSeller;
                $totalSellerParticipations += $totalSellerInSet;
                $totalRemainingWithSeller += $remainingWithSeller;
            } else {
                // Entidad→admin: físicas no devueltas + digitales SOLO vendidas (precio según LOTTERY_DONATION_RECIPIENT)
                $fisicasInSet = Participation::forUser(auth()->user())
                    ->where('set_id', $setId)
                    ->where('status', '!=', 'anulada')
                    ->where('status', '!=', 'devuelta')
                    ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                    ->count();
                $returnedFisicasInSet = $participations
                    ->where('set_id', $setId)
                    ->filter(fn ($p) => $p->participation_code === null || !str_starts_with((string) $p->participation_code, '1D/'))
                    ->count();
                $toLiquidateFisicas = max(0, $fisicasInSet - $returnedFisicasInSet);
                $digitalesVendidasInSet = Participation::forUser(auth()->user())
                    ->where('set_id', $setId)
                    ->sold()
                    ->whereRaw("participation_code LIKE '1D/%'")
                    ->count();
                $soldInSet = $allInSet - $returnedInSet;
                $qtyFallback = $toLiquidateFisicas + $digitalesVendidasInSet;
                $setLiquidation = $qtyFallback * $pricePerParticipation;
                $playedExactFallback += $qtyFallback * (float) ($set->played_amount ?? 0);
                $donationFallback += $qtyFallback * (float) ($set->donation_amount ?? 0);
                $adminSetsWithCountsFallback[] = ['set' => $set, 'count' => $qtyFallback];
            }

            Log::info("Set $setId stats:", [
                'total_in_set' => $totalInSet,
                'in_pool' => $allInSet,
                'returned' => $returnedInSet,
                'sold' => $soldInSet,
                'price' => $pricePerParticipation,
                'liquidation' => $setLiquidation,
                'tipo_devolucion' => $tipoDevolucion
            ]);

            $setsInfo[] = [
                'set_id' => $setId,
                'set_name' => $set->set_name,
                'total_participations' => $totalSellerInSet,
                'sold_participations' => $soldInSet,
                'returned_participations' => $returnedInSet,
                'available_participations' => 0,
                'price_per_participation' => $pricePerParticipation,
                'total_liquidation' => $setLiquidation
            ];

            $totalParticipations += $totalInSet;
            $totalSold += $soldInSet;
            $totalReturned += $returnedInSet;
            $totalLiquidation += $setLiquidation;
        }

        // Para la UI: administración = ventas que quedarán (Total - Devueltas). Vendedor = participaciones que quedan a liquidar (las que siguen con el vendedor)
        $ventasRegistradasDisplay = $tipoDevolucion === 'vendedor' ? $totalRemainingWithSeller : ($totalParticipations - $totalReturned);

        // Devolución vendedor: mostrar total del vendedor en el set (ej. 100), no solo las devueltas
        $totalParticipationsDisplay = $tipoDevolucion === 'vendedor' ? $totalSellerParticipations : $totalParticipations;

        $lotteryForFallback = Lottery::find((int) $lotteryId, ['id', 'ticket_price']);
        $fullDecimosFallbackOverride = null;
        $numbersBreakdownFallback = [];
        if ($tipoDevolucion !== 'vendedor') {
            if ($adminSetsWithCountsFallback !== []) {
                $perNumFallback = self::calculatePerNumberLiquidation($adminSetsWithCountsFallback, $lotteryForFallback);
                $totalLiquidation = $perNumFallback['total_liquidation'];
                $playedExactFallback = $perNumFallback['played_exact'];
                $fullDecimosFallbackOverride = $perNumFallback['full_decimos_count'];
                $numbersBreakdownFallback = $perNumFallback['numbers_breakdown'];
            } else {
                $totalLiquidation = self::roundUpToDecimo((float) $totalLiquidation, $lotteryForFallback);
            }
        }

        $paymentFieldsFallback = $this->sellerLiquidationPaymentFields(
            $tipoDevolucion,
            $sellerId,
            $lotteryId,
            (float) $totalLiquidation,
            $participations->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $tipoDevolucion === 'vendedor'
        );

        $summary = $this->appendSpecialPrizeSummaryFields(array_merge([
            'total_participations' => $totalParticipationsDisplay,
            'sold_participations' => $totalSold,
            'ventas_registradas' => $ventasRegistradasDisplay,
            'returned_participations' => $totalReturned,
            'available_participations' => 0,
            'total_liquidation' => $totalLiquidation,
            'sets_info' => $setsInfo,
        ], $paymentFieldsFallback, self::buildEconomicBreakdownFields(
            $playedExactFallback,
            $donationFallback,
            (float) $totalLiquidation,
            (float) ($paymentFieldsFallback['registered_payments'] ?? 0),
            $lotteryForFallback,
            $tipoDevolucion,
            $fullDecimosFallbackOverride,
            $numbersBreakdownFallback
        )), $tipoDevolucion, (int) $lotteryId, $setIds);

        Log::info('Final summary:', $summary);

        return response()->json([
            'success' => true,
            'summary' => $summary
        ]);
    }

    /**
     * Generar botones de acción para DataTable
     */
    private function generateActions($id)
    {
        $user = $this->currentUser();
        $view = '
            <a href="' . route('devolutions.show', $id) . '" class="btn btn-sm btn-light" title="Ver detalle">
                <img src="' . url('assets/form-groups/eye.svg') . '" alt="" width="12">
                </a>';

        if ($user && $user->isEntityPanelReadOnly()) {
            return $view;
        }

        return $view . '
                <button type="button" class="btn btn-sm btn-danger btn-eliminar-devolucion" 
                        data-id="' . $id . '" data-name="Devolución #' . $id . '" title="Eliminar">
                <i class="ri-delete-bin-6-line"></i>
                </button>
        ';
    }

    /**
     * Obtener pagos de una devolución
     */
    public function getPayments($id)
    {
        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        $devolution = Devolution::forUser(auth()->user())->findOrFail($id);
        if (! $this->currentUser()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
            return response()->json(['success' => false, 'message' => 'Sin permiso.'], 403);
        }
        $payments = $devolution->payments()->orderBy('created_at', 'desc')->get();

        return response()->json([
            'success' => true,
            'payments' => $payments,
        ]);
    }

    /**
     * Agregar nuevos pagos a una devolución (puede ser múltiple)
     */
    public function addPayment(Request $request, $id)
    {
        try {
            if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
                return $resp;
            }

            $devolution = Devolution::forUser(auth()->user())->findOrFail($id);
            if (! $this->currentUser()->canManageEntityDevolutions((int) $devolution->entity_id)) {
                return response()->json(['success' => false, 'message' => 'Sin permiso.'], 403);
            }
            if ($resp = $this->forbidEntityManagerAdminLiquidationPayments($devolution)) {
                return $resp;
            }

            $data = $request->validate([
                'pagos' => 'required|array',
                'pagos.*.amount' => 'required|numeric|min:0.01',
                'pagos.*.payment_method' => 'required|in:efectivo,bizum,transferencia,otro',
                'notes' => 'nullable|string|max:1000'
            ]);

            $paymentsCreated = [];

            foreach ($data['pagos'] as $pago) {
                $payment = DevolutionPayment::create([
                    'devolution_id' => $devolution->id,
                    'amount' => $pago['amount'],
                    'payment_method' => $pago['payment_method'],
                    'from_number' => null,
                    'notes' => $data['notes'] ?? 'Pago agregado - ' . ucfirst($pago['payment_method']),
                    'payment_date' => now()
                ]);

                $paymentsCreated[] = $payment;
            }

            return response()->json([
                'success' => true,
                'message' => 'Pagos agregados correctamente',
                'payments' => $paymentsCreated
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al agregar los pagos: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Actualizar un pago existente
     */
    public function updatePayment(Request $request, $devolutionId, $paymentId)
    {
        try {
            if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
                return $resp;
            }

            $devolution = Devolution::forUser(auth()->user())->findOrFail($devolutionId);
            if (! $this->currentUser()->canManageEntityDevolutions((int) $devolution->entity_id)) {
                return response()->json(['success' => false, 'message' => 'Sin permiso.'], 403);
            }
            if ($resp = $this->forbidEntityManagerAdminLiquidationPayments($devolution)) {
                return $resp;
            }

            $payment = DevolutionPayment::where('devolution_id', $devolution->id)
                ->where('id', $paymentId)
                ->firstOrFail();

            $data = $request->validate([
                'amount' => 'required|numeric|min:0.01',
                'payment_method' => 'required|in:efectivo,bizum,transferencia,otro',
                'from_number' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:1000'
            ]);

            $payment->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Pago actualizado correctamente',
                'payment' => $payment
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar el pago: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Eliminar un pago
     */
    public function deletePayment($devolutionId, $paymentId)
    {
        try {
            if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
                return $resp;
            }

            $user = $this->currentUser();
            if (! $user->isSuperAdmin() && ! $user->isAdministration()) {
                return response()->json(['success' => false, 'message' => 'Solo Administración o Super Administrador pueden borrar apuntes económicos.'], 403);
            }

            $devolution = Devolution::forUser($user)->findOrFail($devolutionId);
            if (! $user->canManageEntityDevolutions((int) $devolution->entity_id)) {
                return response()->json(['success' => false, 'message' => 'Sin permiso.'], 403);
            }
            if ($resp = $this->forbidEntityManagerAdminLiquidationPayments($devolution)) {
                return $resp;
            }

            $payment = DevolutionPayment::where('devolution_id', $devolution->id)
                ->where('id', $paymentId)
                ->firstOrFail();

            $payment->delete();

            return response()->json([
                'success' => true,
                'message' => 'Apunte económico eliminado correctamente.',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el pago: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Evita duplicar un apunte económico idéntico por doble clic (mismo bloque, importe y método en ~2 min).
     */
    private function findRecentDuplicateEconomicPayment(
        int $entityId,
        int $lotteryId,
        int $reserveId,
        float $signedAmount,
        string $paymentMethod,
        int $withinSeconds = 120
    ): ?DevolutionPayment {
        $reserveIds = $this->reserveIdsForInventoryPool($reserveId);

        return DevolutionPayment::query()
            ->where('payment_method', $paymentMethod)
            ->whereBetween('amount', [$signedAmount - 0.009, $signedAmount + 0.009])
            ->where('created_at', '>=', now()->subSeconds($withinSeconds))
            ->whereHas('devolution', function ($q) use ($entityId, $lotteryId, $reserveIds) {
                $q->where('entity_id', $entityId)
                    ->where('lottery_id', $lotteryId)
                    ->whereNull('seller_id')
                    ->where(function ($qq) use ($reserveIds) {
                        $qq->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
                    });
            })
            ->orderByDesc('id')
            ->first();
    }

    private function notifyEntityManagerOfAnnulment(int $entityId, int $count, string $motivo): void
    {
        try {
            $user = Entity::with('manager.user.fcmTokens')->find($entityId)?->manager?->user;
            if (! $user || $user->fcmTokens->isEmpty() || $user->shouldExcludeFromOperationalPushRecipients()) {
                return;
            }
            $firebase = app(\App\Services\FirebaseServiceModern::class);
            foreach ($user->fcmTokens->pluck('token')->unique() as $token) {
                $firebase->sendToDevice(
                    $token,
                    'Participaciones anuladas',
                    "Se han anulado {$count} participación(es). Motivo: {$motivo}",
                    ['type' => 'participation_update', 'event' => 'cancelled_bulk', 'entity_id' => (string) $entityId, 'count' => (string) $count]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar el aviso de anulación al gestor', ['entity_id' => $entityId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Un solo push por operación de devolución (evita N avisos en iOS/Android).
     */
    private function notifyDevolutionReturnedBulk(int $entityId, int $devolutionId, string $tipoDevolucion, bool $sendOfflineSignToApp = false): void
    {
        try {
            $countAdmin = DevolutionDetail::query()
                ->where('devolution_id', $devolutionId)
                ->where('action', 'devolver')
                ->count();
            $countSeller = DevolutionDetail::query()
                ->where('devolution_id', $devolutionId)
                ->where('action', 'devolver_vendedor')
                ->count();
            $count = $countAdmin + $countSeller;
            if ($count <= 0) {
                return;
            }

            $entity = Entity::with(['manager.user.fcmTokens'])->find($entityId);
            $manager = $entity?->manager?->user;
            $dev = Devolution::with(['seller.user.fcmTokens', 'lottery:id,name'])->find($devolutionId);
            $seller = $dev?->seller;
            $inbox = app(\App\Services\AppInboxNotificationService::class);
            $senderId = $inbox->resolveSenderIdForEntity($entityId);
            $devCode = 'DEV-'.str_pad((string) $devolutionId, 4, '0', STR_PAD_LEFT);
            $sellerName = $seller
                ? trim(implode(' ', array_filter([$seller->name, $seller->last_name, $seller->last_name2])))
                : 'Vendedor';

            if ($tipoDevolucion === 'vendedor' && $seller) {
                $isOfflineSeller = $seller->seller_type === 'externo';

                if (! $isOfflineSeller && $seller->user && $senderId) {
                    $inbox->notifyUser(
                        recipientUserId: (int) $seller->user->id,
                        entityId: $entityId,
                        administrationId: $entity?->administration_id ? (int) $entity->administration_id : null,
                        senderId: $senderId,
                        kind: 'devolution_seller_confirm',
                        title: '↩️ Confirma tu devolución '.$devCode,
                        message: ($entity?->name ?? 'Tu entidad')." ha registrado la devolución {$devCode} ({$count} participación(es)). Ábrela para confirmarla.",
                        meta: [
                            'type' => 'devolution_seller_confirm',
                            'devolution_id' => (int) $devolutionId,
                            'devolution_code' => $devCode,
                            'entity_id' => (int) $entityId,
                            'entity_name' => $entity?->name,
                            'lottery_name' => $dev?->lottery?->name,
                            'count' => (int) $count,
                        ],
                        sendPush: true
                    );
                } elseif ($isOfflineSeller && $sendOfflineSignToApp && $manager && $senderId) {
                    $inbox->notifyUser(
                        recipientUserId: (int) $manager->id,
                        entityId: $entityId,
                        administrationId: $entity?->administration_id ? (int) $entity->administration_id : null,
                        senderId: $senderId,
                        kind: 'devolution_offline_sign',
                        title: '✍️ Recoger firma · '.$devCode,
                        message: "Devolución de {$sellerName} ({$count} participación(es)). Pulsa para abrir el espacio de firma del vendedor.",
                        meta: [
                            'type' => 'devolution_offline_sign',
                            'devolution_id' => (int) $devolutionId,
                            'devolution_code' => $devCode,
                            'entity_id' => (int) $entityId,
                            'entity_name' => $entity?->name,
                            'lottery_name' => $dev?->lottery?->name,
                            'seller_name' => $sellerName,
                            'seller_email' => $seller->email,
                            'count' => (int) $count,
                        ],
                        sendPush: true
                    );
                }

                // Si es vendedor online, avisamos también por push informativo al gestor (sin duplicar si ya recibió el de firma offline)
                if (! $isOfflineSeller && $manager && ! $manager->fcmTokens->isEmpty() && ! $manager->shouldExcludeFromOperationalPushRecipients()) {
                    $firebase = app(\App\Services\FirebaseServiceModern::class);
                    foreach ($manager->fcmTokens->pluck('token')->unique() as $token) {
                        $firebase->sendToDevice(
                            $token,
                            '↩️ Participaciones devueltas',
                            "{$sellerName}: {$count} participación(es) devueltas (pendiente de aceptación en App).",
                            [
                                'type' => 'participation_update',
                                'event' => 'returned_bulk',
                                'entity_id' => (string) $entityId,
                                'devolution_id' => (string) $devolutionId,
                                'count' => (string) $count,
                            ]
                        );
                    }
                }

                return;
            }

            $recipients = collect();
            if ($manager) {
                $recipients->push($manager);
            }

            $title = '↩️ Participaciones devueltas';
            $body = $countAdmin > 0
                ? ($count === 1
                    ? '1 participación ha sido devuelta a la administración.'
                    : "{$count} participaciones han sido devueltas a la administración.")
                : ($count === 1
                    ? '1 participación ha sido devuelta por el vendedor.'
                    : "{$count} participaciones han sido devueltas por el vendedor.");

            $firebase = app(\App\Services\FirebaseServiceModern::class);
            $seenTokens = [];
            foreach ($recipients->unique('id') as $user) {
                if (! $user || $user->fcmTokens->isEmpty() || $user->shouldExcludeFromOperationalPushRecipients()) {
                    continue;
                }
                foreach ($user->fcmTokens->pluck('token')->unique() as $token) {
                    if (isset($seenTokens[$token])) {
                        continue;
                    }
                    $seenTokens[$token] = true;
                    $firebase->sendToDevice(
                        $token,
                        $title,
                        $body,
                        [
                            'type' => 'participation_update',
                            'event' => 'returned_bulk',
                            'entity_id' => (string) $entityId,
                            'devolution_id' => (string) $devolutionId,
                            'count' => (string) $count,
                        ]
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar el aviso agrupado de devolución', [
                'devolution_id' => $devolutionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * El vendedor online acepta desde la App su devolución registrada.
     */
    public function apiAcceptDevolution(int $id, Request $request): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }
        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        $devolution = Devolution::with('seller')->findOrFail($id);
        $isSellerOwner = $devolution->seller && (int) $devolution->seller->user_id === (int) $user->id;
        $canManage = $user->canManageEntityDevolutions((int) $devolution->entity_id);
        if (! $isSellerOwner && ! $canManage) {
            return response()->json(['success' => false, 'message' => 'Sin permisos para confirmar esta devolución.'], 403);
        }

        if (! $devolution->seller_accepted_at) {
            $devolution->seller_accepted_at = now();
            $devolution->seller_accepted_by_user_id = (int) $user->id;
            $devolution->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Devolución aceptada correctamente.',
            'seller_accepted_at' => $devolution->seller_accepted_at->format('d/m/Y H:i'),
            'pdf_url' => \Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.devolution', ['id' => $devolution->id]),
        ]);
    }

    /**
     * Guarda la firma manuscrita (PNG base64) del vendedor offline y/o gestor en una devolución.
     */
    public function apiSignDevolution(int $id, Request $request): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        $devolution = Devolution::with('seller')->findOrFail($id);
        if (! $user->canManageEntityDevolutions((int) $devolution->entity_id)) {
            return response()->json(['success' => false, 'message' => 'Sin permisos para firmar esta devolución.'], 403);
        }

        $validated = $request->validate([
            'seller_signature' => ['required', 'string'],
            'manager_signature' => ['nullable', 'string'],
        ]);

        $savePng = function (string $dataUrl, string $prefix) use ($devolution): string {
            if (! preg_match('/^data:image\/png;base64,(.+)$/i', $dataUrl, $m)) {
                throw new \InvalidArgumentException('La firma debe enviarse en formato PNG base64.');
            }
            $bin = base64_decode($m[1], true);
            if ($bin === false || strlen($bin) < 64) {
                throw new \InvalidArgumentException('Imagen de firma inválida o vacía.');
            }
            $dir = storage_path('app/public/devolution-signatures');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $filename = 'dev_'.$devolution->id.'_'.$prefix.'_'.time().'.png';
            file_put_contents($dir.'/'.$filename, $bin);

            return 'devolution-signatures/'.$filename;
        };

        try {
            $devolution->seller_signature_path = $savePng($validated['seller_signature'], 'seller');
            $devolution->seller_signed_at = now();
            if (! empty($validated['manager_signature'])) {
                $devolution->manager_signature_path = $savePng($validated['manager_signature'], 'manager');
                $devolution->manager_signed_at = now();
            }
            $devolution->save();
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Firma guardada correctamente. El PDF oficial ya incluye la firma.',
            'seller_signed_at' => $devolution->seller_signed_at?->format('d/m/Y H:i'),
            'pdf_url' => \Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.devolution', ['id' => $devolution->id]),
        ]);
    }

    /**
     * Envía por email el justificante PDF (con firma si existe) al vendedor offline.
     */
    public function apiSendSignedEmail(int $id, Request $request, \App\Services\DevolutionSinglePdfService $pdfHelper): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        $devolution = Devolution::with(['seller', 'entity', 'lottery'])->findOrFail($id);
        if (! $user->canManageEntityDevolutions((int) $devolution->entity_id)) {
            return response()->json(['success' => false, 'message' => 'Sin permisos para enviar este documento.'], 403);
        }

        $email = trim((string) ($request->input('email') ?: $devolution->seller?->email ?: ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'El vendedor no tiene un correo electrónico válido.'], 422);
        }

        $built = $pdfHelper->build($devolution->id);
        $devCode = 'DEV-'.str_pad((string) $devolution->id, 4, '0', STR_PAD_LEFT);
        $entityName = $devolution->entity?->name ?? 'Entidad';
        $lotteryName = $devolution->lottery?->name ?? 'Sorteo';

        \Illuminate\Support\Facades\Mail::raw(
            "Hola,\n\nAdjuntamos el justificante oficial en PDF de tu devolución {$devCode} ({$entityName} · {$lotteryName}).\n\nUn saludo,\nEquipo de Gestión · PARTILOT",
            function ($message) use ($email, $devCode, $built) {
                $message->to($email)
                    ->subject("Justificante oficial de devolución {$devCode} - PARTILOT")
                    ->attachData($built['binary'], $built['filename'], ['mime' => 'application/pdf']);
            }
        );

        return response()->json([
            'success' => true,
            'message' => "Justificante PDF enviado correctamente a {$email}.",
        ]);
    }

    /**
     * El vendedor online acepta desde la App un ingreso parcial / liquidación.
     */
    public function apiAcceptSellerSettlement(int $id, Request $request): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }
        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        $ss = SellerSettlement::with(['seller.entities', 'payments'])->findOrFail($id);
        $entityId = (int) ($ss->seller?->entities?->first()?->id ?? 0);
        $isSellerOwner = $ss->seller && (int) $ss->seller->user_id === (int) $user->id;
        $canManage = $entityId && $user->canManageEntityDevolutions($entityId);
        if (! $isSellerOwner && ! $canManage) {
            return response()->json(['success' => false, 'message' => 'Sin permisos para confirmar esta liquidación.'], 403);
        }

        if (! $ss->seller_accepted_at) {
            $ss->seller_accepted_at = now();
            $ss->seller_accepted_by_user_id = (int) $user->id;
            $ss->save();
        }

        $lastPayment = $ss->payments->sortByDesc('id')->first();
        $pdfUrl = $lastPayment
            ? \Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.seller-payment', ['settlementPaymentId' => $lastPayment->id])
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Ingreso / liquidación aceptada correctamente.',
            'seller_accepted_at' => $ss->seller_accepted_at->format('d/m/Y H:i'),
            'pdf_url' => $pdfUrl,
        ]);
    }

    /**
     * Guarda la firma manuscrita (PNG base64) del vendedor offline en un ingreso parcial / liquidación.
     */
    public function apiSignSellerSettlement(int $id, Request $request): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        $ss = SellerSettlement::with(['seller.entities', 'payments'])->findOrFail($id);
        $entityId = (int) ($ss->seller?->entities?->first()?->id ?? 0);
        if (! $entityId || ! $user->canManageEntityDevolutions($entityId)) {
            return response()->json(['success' => false, 'message' => 'Sin permisos para firmar esta liquidación.'], 403);
        }

        $validated = $request->validate([
            'seller_signature' => ['required', 'string'],
        ]);

        if (! preg_match('/^data:image\/png;base64,(.+)$/i', $validated['seller_signature'], $m)) {
            return response()->json(['success' => false, 'message' => 'La firma debe enviarse en formato PNG base64.'], 422);
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || strlen($bin) < 64) {
            return response()->json(['success' => false, 'message' => 'Imagen de firma inválida o vacía.'], 422);
        }

        $dir = storage_path('app/public/devolution-signatures');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = 'ss_'.$ss->id.'_seller_'.time().'.png';
        file_put_contents($dir.'/'.$filename, $bin);

        $ss->seller_signature_path = 'devolution-signatures/'.$filename;
        $ss->seller_signed_at = now();
        $ss->save();

        $lastPayment = $ss->payments->sortByDesc('id')->first();
        $pdfUrl = $lastPayment
            ? \Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.seller-payment', ['settlementPaymentId' => $lastPayment->id])
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Firma guardada correctamente. El justificante PDF ya incluye la firma.',
            'seller_signed_at' => $ss->seller_signed_at->format('d/m/Y H:i'),
            'pdf_url' => $pdfUrl,
        ]);
    }

    /**
     * Envía por email el justificante PDF de ingreso/liquidación al vendedor offline.
     */
    public function apiSendSellerSettlementSignedEmail(int $id, Request $request, \App\Services\DevolutionSinglePdfService $pdfHelper): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        $ss = SellerSettlement::with(['seller.entities', 'lottery', 'payments'])->findOrFail($id);
        $entity = $ss->seller?->entities?->first();
        $entityId = (int) ($entity?->id ?? 0);
        if (! $entityId || ! $user->canManageEntityDevolutions($entityId)) {
            return response()->json(['success' => false, 'message' => 'Sin permisos para enviar este documento.'], 403);
        }

        $email = trim((string) ($request->input('email') ?: $ss->seller?->email ?: ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'El vendedor no tiene un correo electrónico válido.'], 422);
        }

        $lastPayment = $ss->payments->sortByDesc('id')->firstOrFail();
        $pdfResp = $this->renderSellerSettlementPaymentPdfResponse((int) $lastPayment->id, $pdfHelper, $user, false);
        $code = 'LIQ-V-'.str_pad((string) $lastPayment->id, 4, '0', STR_PAD_LEFT);
        $entityName = $entity?->name ?? 'Entidad';
        $lotteryName = $ss->lottery?->name ?? 'Sorteo';

        \Illuminate\Support\Facades\Mail::raw(
            "Hola,\n\nAdjuntamos el justificante oficial en PDF de tu ingreso / liquidación {$code} ({$entityName} · {$lotteryName}).\n\nUn saludo,\nEquipo de Gestión · PARTILOT",
            function ($message) use ($email, $code, $lastPayment, $pdfResp) {
                $message->to($email)
                    ->subject("Justificante de liquidación {$code} - PARTILOT")
                    ->attachData($pdfResp->getContent(), 'justificante_pago_vendedor_'.$lastPayment->id.'.pdf', ['mime' => 'application/pdf']);
            }
        );

        return response()->json([
            'success' => true,
            'message' => "Justificante PDF enviado correctamente a {$email}.",
        ]);
    }

    /**
     * Procesar anulación de participaciones
     */
    private function procesarAnulacion(Request $request)
    {
        Log::info("=== INICIANDO PROCESAMIENTO DE ANULACIÓN ===");

        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        @set_time_limit(300);

        try {
            DB::beginTransaction();
            Log::info("Transacción de anulación iniciada");

            $data = $request->validate([
                'entity_id' => 'required|exists:entities,id',
                'lottery_id' => 'required|exists:lotteries,id',
                'set_id' => 'nullable|exists:sets,id',
                'reserve_id' => 'nullable|exists:reserves,id',
                'participations' => 'required|array|min:1',
                'participations.*' => 'integer|exists:participations,id',
                'motivo' => 'required|string|max:500'
            ]);

            if (!$this->currentUser()->canAccessEntity((int) $data['entity_id'])) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes permisos para gestionar anulaciones de esta entidad'
                ], 403);
            }

            if ($response = $this->devolutionEntityPermissionErrorIfAny((int) $data['entity_id'])) {
                DB::rollBack();

                return $response;
            }

            if (!empty($data['set_id'])) {
                Set::forUser(auth()->user())->findOrFail($data['set_id']);
            }

            $now = Carbon::now();
            $userId = auth()->id();

            // Obtener las participaciones a anular
            $participations = Participation::forUser(auth()->user())
                ->whereIn('id', $data['participations'])->get();
            
            if ($participations->isEmpty()) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No se encontraron participaciones para anular'
                ], 400);
            }

            // VALIDAR: Rechazar participaciones que ya están anuladas
            $yaAnuladas = $participations->where('status', 'anulada');
            if ($yaAnuladas->count() > 0) {
                DB::rollBack();
                $codigosAnulados = $yaAnuladas->map(fn ($p) => $p->display_participation_code)->toArray();
                return response()->json([
                    'success' => false,
                    'message' => 'Las siguientes participaciones ya están anuladas: ' . implode(', ', $codigosAnulados)
                ], 400);
            }

            $noAnulables = $participations->reject(fn ($p) => in_array($p->status, Participation::returnableDevolutionStatuses(), true));
            if ($noAnulables->isNotEmpty()) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Solo se pueden anular participaciones disponibles o asignadas (no vendidas, pagadas ni devueltas): '
                        . $noAnulables->take(20)->map(fn ($p) => $p->display_participation_code)->implode(', ')
                        . ($noAnulables->count() > 20 ? ' y ' . ($noAnulables->count() - 20) . ' más' : ''),
                ], 400);
            }
            // Sin observer: con cientos de participaciones dispararía un push síncrono por cada una.
            foreach ($participations->pluck('id')->chunk(500) as $idsChunk) {
                Participation::whereIn('id', $idsChunk->all())->update([
                    'status' => 'anulada',
                    'cancellation_reason' => $data['motivo'],
                    'cancelled_by' => $userId,
                    'cancellation_date' => $now->format('Y-m-d'),
                    'updated_at' => $now,
                ]);
            }

            foreach ($participations as $participation) {
                ParticipationActivityLog::log($participation->id, 'cancelled', [
                    'entity_id' => $participation->entity_id,
                    'seller_id' => $participation->seller_id,
                    'old_status' => $participation->status,
                    'new_status' => 'anulada',
                    'description' => 'Participación anulada: ' . $data['motivo'],
                    'metadata' => [
                        'cancellation_reason' => $data['motivo'],
                        'cancelled_by' => $userId,
                        'cancellation_date' => $now->format('Y-m-d'),
                    ],
                ]);
            }
            // Crear registro de devolución para auditoría
            Log::info("Creando registro de devolución para anulación", [
                'entity_id' => $data['entity_id'],
                'lottery_id' => $data['lottery_id'],
                'participations_count' => $participations->count()
            ]);
            
            $devolution = Devolution::create([
                'entity_id' => $data['entity_id'],
                'lottery_id' => $data['lottery_id'],
                'reserve_id' => $this->resolveReserveIdForStore(
                    $data,
                    $participations->pluck('id')->map(fn ($id) => (int) $id)->all()
                ),
                'seller_id' => null, // Las anulaciones no tienen vendedor
                'user_id' => $userId,
                'total_participations' => $participations->count(),
                'return_reason' => "Anulación: {$data['motivo']}",
                'devolution_date' => $now->format('Y-m-d'),
                'devolution_time' => $now->format('H:i:s'),
                'status' => 'procesada', // Status normal como otras devoluciones
                'notes' => "Anulación de {$participations->count()} participaciones"
            ]);
            
            Log::info("Devolución creada exitosamente", [
                'devolution_id' => $devolution->id
            ]);

            // Crear detalles de anulación
            Log::info("Creando detalles de anulación", [
                'devolution_id' => $devolution->id,
                'participations_count' => $participations->count()
            ]);
            
            foreach ($participations->chunk(500) as $chunk) {
                DevolutionDetail::insert($chunk->map(fn ($participation) => [
                    'devolution_id' => $devolution->id,
                    'participation_id' => $participation->id,
                    'action' => 'anular',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all());
            }
            
            Log::info("Detalles de anulación creados exitosamente");

            DB::commit();

            $this->notifyEntityManagerOfAnnulment((int) $data['entity_id'], $participations->count(), $data['motivo']);
            
            Log::info("=== TRANSACCIÓN DE ANULACIÓN CONFIRMADA EXITOSAMENTE ===", [
                'devolution_id' => $devolution->id,
                'participaciones_anuladas' => $participations->count()
            ]);

            return response()->json([
                'success' => true,
                'message' => "Anulación procesada correctamente. Se anularon {$participations->count()} participaciones.",
                'data' => [
                    'devolution_id' => $devolution->id,
                    'participaciones_anuladas' => $participations->count()
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Error en anulación de participaciones', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al procesar la anulación: ' . $e->getMessage()
            ], 500);
        }
    }

    private function sellerLiquidationWarningIfAny(Request $request): ?\Illuminate\Http\JsonResponse
    {
        $tipo = (string) $request->input('tipo_devolucion', 'administracion');
        if ($tipo === 'vendedor' || $tipo === 'anulacion') {
            return null;
        }

        $entityId = (int) $request->input('entity_id', 0);
        $lotteryId = (int) $request->input('lottery_id', 0);
        if ($entityId <= 0 || $lotteryId <= 0) {
            return null;
        }

        $liquidationService = app(SellerLiquidationService::class);
        $breakdown = $liquidationService->pendingBreakdownForEntityLottery($entityId, $lotteryId);
        $assignedUnsold = (int) array_sum(array_column($breakdown, 'assigned_unsold'));
        $physicalInHand = (int) array_sum(array_column($breakdown, 'physical_in_hand'));
        $pending = (float) array_sum(array_column($breakdown, 'pending_amount'));

        // Solo bloquear si hay stock asignado Y todavía hay deuda: si el importe pendiente es 0,
        // el vendedor ya liquidó ese stock (no se puede devolver por AUD-041) y no hay que frenar admin.
        if ($assignedUnsold > 0 && $pending > 0.009) {
            return response()->json([
                'success' => false,
                'requires_confirmation' => false,
                'blocking' => true,
                'warning_code' => 'seller_assigned_pending',
                'message' => 'No se puede devolver ni liquidar a la administración mientras haya participaciones asignadas a vendedores con importe pendiente. '
                    .'Hay '.$assignedUnsold.' participación(es) sin vender en mano de vendedores y '
                    .number_format($pending, 2, ',', '.').' € pendientes: primero deben devolver o liquidar '
                    .'(devolución vendedor → entidad) y luego continuar con la administración.',
                'seller_pending_amount' => round($pending, 2),
                'assigned_unsold_total' => $assignedUnsold,
                'physical_in_hand_total' => $physicalInHand,
                'sellers' => $breakdown,
            ], 422);
        }

        if ($pending <= 0 || $request->boolean('acknowledge_seller_liquidation_warning')) {
            return null;
        }

        $message = 'Hay vendedores con liquidación pendiente para este sorteo ('.number_format($pending, 2, ',', '.').' €). '
            .'Puedes continuar, pero conviene que liquiden antes.';

        return response()->json([
            'success' => false,
            'requires_confirmation' => true,
            'warning_code' => 'seller_liquidation_pending',
            'message' => $message,
            'seller_pending_amount' => round($pending, 2),
            'physical_in_hand_total' => 0,
            'sellers' => $breakdown,
        ], 409);
    }

    private function administrationSkipsPrizePaymentMode(): bool
    {
        $user = $this->currentUser();

        return $user && ($user->isSuperAdmin() || $user->isAdministration());
    }

    protected function validateAdministrationLiquidationLegalRequirements(Request $request): ?JsonResponse
    {
        $soloDevolucion = filter_var($request->input('solo_devolucion', false), FILTER_VALIDATE_BOOLEAN);
        $tipo = (string) $request->input('tipo_devolucion', 'administracion');
        if ($tipo === 'anulacion' || $tipo === 'vendedor' || $soloDevolucion) {
            return null;
        }

        if ($this->administrationSkipsPrizePaymentMode()) {
            return null;
        }

        if (empty($request->input('prize_payment_mode'))) {
            return response()->json([
                'success' => false,
                'message' => 'Debes seleccionar la modalidad de pago de premios (presencial u online) antes de liquidar.',
            ], 422);
        }

        return $this->validateDefinitiveLiquidationPhrase($request, true);
    }

    protected function validateDefinitiveLiquidationPhrase(Request $request, bool $required): ?JsonResponse
    {
        if (! $required) {
            return null;
        }

        $expected = (string) config('legal_prizes.definitive_liquidation.confirmation_phrase', 'CONFIRMO LIQUIDACIÓN');
        $text = trim((string) $request->input('confirmacion_liquidacion_definitiva', ''));
        if ($text !== $expected) {
            return response()->json([
                'success' => false,
                'message' => 'Debes escribir exactamente «'.$expected.'» para confirmar la liquidación definitiva.',
            ], 422);
        }

        return null;
    }
}
