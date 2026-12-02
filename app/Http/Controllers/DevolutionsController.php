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
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DevolutionsController extends Controller
{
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
        bool $overwriteLiquidation = false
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
            ->eligibleParticipations((int) $sellerId, (int) $lotteryId)
            ->reject(fn ($p) => in_array((int) $p->id, $returnIds, true))
            ->sum(fn ($p) => SellerSettlementRegistrationService::participationPrice($p)), 2);
        $registeredPayments = round($settlementService->previousPaid((int) $sellerId, (int) $lotteryId), 2);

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
        $user = auth()->user();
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

        $user = auth()->user();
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
        $user = auth()->user();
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
        $user = auth()->user();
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
        $user = auth()->user();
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

        $query = Devolution::with([
            'entity',
            'lottery',
            'reserve',
            'seller',
            'user',
            'payments',
            'details.participation.set.reserve',
        ])
            ->forUser(auth()->user());

        if ($entityFilterId !== null) {
            if (! auth()->user()->canManageEntityDevolutions($entityFilterId)) {
                abort(403, 'No tienes permisos para gestionar devoluciones de esta entidad.');
            }

            $query->where('entity_id', $entityFilterId);
        }

        $this->scopeDevolutionsToManagedEntities($query);
        $devolutions = $query
            ->orderBy('devolution_date', 'desc')
            ->orderBy('devolution_time', 'desc')
            ->get();

        $latestCumulativePdfByReserve = [];
        foreach ($devolutions as $dev) {
            $rid = $dev->resolvedReserveId();
            if (! $rid || isset($latestCumulativePdfByReserve[$rid])) {
                continue;
            }
            $latestId = Devolution::latestIdForReserve($rid);
            if ($latestId) {
                $latestCumulativePdfByReserve[$rid] = $latestId;
            }
        }

        return view('devolutions.index', compact('devolutions', 'latestCumulativePdfByReserve'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        if (auth()->user()->isEntityPanelReadOnly()) {
            return redirect()->route('devolutions.index')->with(
                'error',
                'La cuenta de panel de la entidad solo puede consultar devoluciones. Para tramitarlas use el usuario del gestor responsable.'
            );
        }

        $autoSelectEntityId = \App\Support\PanelSelectionResolver::implicitEntityId(auth()->user());
        $user = auth()->user();
        $canLiquidateToAdministration = $user->isSuperAdmin() || $user->isAdministration();

        // Atajo desde /devolutions/liquidate: preselección sin cambiar el comportamiento del wizard
        $bootstrapEntityId = (int) $request->query('entity_id', 0) ?: null;
        $bootstrapLotteryId = (int) $request->query('lottery_id', 0) ?: null;
        $bootstrapTipo = (string) $request->query('tipo', '');
        $bootstrapSellerId = (int) $request->query('seller_id', 0) ?: null;
        $bootstrapReserveId = (int) $request->query('reserve_id', 0) ?: null;
        if ($bootstrapEntityId && auth()->user()->canAccessEntity($bootstrapEntityId)) {
            $autoSelectEntityId = $bootstrapEntityId;
        }
        $liquidateBootstrap = [
            'entity_id' => $bootstrapEntityId,
            'lottery_id' => $bootstrapLotteryId,
            'tipo' => in_array($bootstrapTipo, ['administracion', 'vendedor'], true) ? $bootstrapTipo : null,
            'seller_id' => $bootstrapSellerId,
            'reserve_id' => $bootstrapReserveId,
            'from_liquidate' => $request->query('from') === 'liquidate',
        ];

        return view('devolutions.create', compact(
            'autoSelectEntityId',
            'canLiquidateToAdministration',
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

        $user = auth()->user();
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

        $user = auth()->user();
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

        $user = auth()->user();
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
                $played = round((float) ($set->played_amount ?? 0), 2);
                $donation = round((float) ($set->donation_amount ?? 0), 2);
                $pvp = round($set->pricePerParticipation(), 2);
                $adminUnit = self::administrationLiquidationUnitPrice($set);
                $lotteryAmount += $count * $played;
                $donationAmount += $count * $donation;
                $pvpAmount += $count * $pvp;
                $totalLiquidation += $count * $adminUnit;
            }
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
                'draw_date' => $lottery->draw_date ? $lottery->draw_date->format('d/m/Y') : null,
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

            if ($task->status === BackgroundTask::STATUS_PENDING) {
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
            $requiresPrizePaymentMode = ! $soloDevolucion && $tipoDevolucionEarly !== 'vendedor';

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

            if (!auth()->user()->canAccessEntity((int) $data['entity_id'])) {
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

            // Entidad→administración: solo superadmin / administración (no gestor de entidad).
            if ($tipoDevolucionEarly !== 'vendedor'
                && ! auth()->user()->canLiquidateEntityToAdministration((int) $data['entity_id'])) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'La liquidación o devolución a administración solo la puede tramitar la administración (o superadmin). El gestor de la entidad no puede registrar ese cobro.',
                ], 403);
            }

            // VALIDAR: Si hay seller_id, verificar que pertenezca a la entidad
            if (!empty($data['seller_id'])) {
                if (!auth()->user()->canAccessSeller((int) $data['seller_id'])) {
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
            if ($tipoDevolucion === 'vendedor' && ! empty($data['seller_id']) && ! empty($data['lottery_id'])) {
                $sellerMoney = $this->sellerLiquidationPaymentFields(
                    'vendedor',
                    $data['seller_id'],
                    $data['lottery_id'],
                    0,
                    $participationsToReturn,
                    true
                );
                $totalLiquidation = (float) $sellerMoney['total_liquidation'];
                $totalParticipations = app(SellerSettlementRegistrationService::class)
                    ->eligibleParticipations((int) $data['seller_id'], (int) $data['lottery_id'])
                    ->reject(fn ($p) => in_array((int) $p->id, array_map('intval', $participationsToReturn), true))
                    ->count();
            }

            $refundToSeller = 0.0;
            if ($tipoDevolucion === 'vendedor' && ! empty($data['seller_id'])) {
                $alreadyPaidBySeller = round(
                    app(SellerSettlementRegistrationService::class)->previousPaid((int) $data['seller_id'], (int) $data['lottery_id']),
                    2
                );
                $refundToSeller = max(0.0, round($alreadyPaidBySeller - (float) $totalLiquidation, 2));
            }

            if ($soloDevolucion) {
                $totalLiquidation = 0;
                $refundToSeller = 0.0;
            }

            // AUD-056: los pagos deben cuadrar con lo pendiente (o con el reembolso por fianza si ya pagó de más).
            if (! $soloDevolucion) {
                $pagosSum = round((float) collect($data['liquidacion']['pagos'] ?? [])->sum(fn ($p) => max(0, (float) ($p['amount'] ?? 0))), 2);
                $expectedPay = round((float) $totalLiquidation, 2);
                if ($tipoDevolucion === 'vendedor' && ! empty($data['seller_id'])) {
                    $alreadyPaid = app(SellerSettlementRegistrationService::class)->previousPaid((int) $data['seller_id'], (int) $data['lottery_id']);
                    $expectedPay = $refundToSeller > 0.009
                        ? $refundToSeller
                        : max(0, round($expectedPay - $alreadyPaid, 2));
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

            // Crear registros de pago múltiples si se proporcionaron
            if (isset($data['liquidacion']['pagos']) && !empty($data['liquidacion']['pagos'])) {
                foreach ($data['liquidacion']['pagos'] as $pago) {
                    $signedAmount = ($tipoDevolucion === 'vendedor' && $refundToSeller > 0.009)
                        ? -abs((float) $pago['amount'])
                        : (float) $pago['amount'];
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
                $sellerParticipations = $settlementService->eligibleParticipations((int) $sellerIdForSell, (int) $data['lottery_id']);
                $sellerTotal = (float) $sellerParticipations->sum(fn ($p) => SellerSettlementRegistrationService::participationPrice($p));
                $previousPaid = $settlementService->previousPaid((int) $sellerIdForSell, (int) $data['lottery_id']);
                $sellerSettlementFromDevolution = SellerSettlement::create([
                    'seller_id' => $sellerIdForSell,
                    'lottery_id' => $data['lottery_id'],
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
                        Entity::find($data['entity_id'])
                    );
                } catch (\Throwable $e) {
                    \Log::warning('Aviso al vendedor tras devolución #'.$devolution->id.': '.$e->getMessage());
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
                \Log::warning('Fallo enviando emails devolución: ' . $e->getMessage());
            }

            $this->notifyDevolutionReturnedBulk(
                (int) $devolution->entity_id,
                (int) $devolution->id,
                (string) ($tipoDevolucion ?? 'administracion')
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

        if (! auth()->user()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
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
    public function downloadPdf(string $id, \App\Services\DevolutionSinglePdfService $pdfService)
    {
        if ($redirect = $this->redirectUnlessDevolutionsWebAccess()) {
            return $redirect;
        }

        $devolution = Devolution::query()
            ->forUser(auth()->user())
            ->findOrFail($id);

        if (! auth()->user()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
            return redirect()->route('dashboard')->with(
                'error',
                'No puede ver este registro.'
            );
        }

        try {
            $built = $pdfService->build((int) $devolution->id);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('devolutions.show', $id)->with('error', $e->getMessage());
        }

        return response($built['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$built['filename'].'"',
        ]);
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

        if (! auth()->user()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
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

        $forceSync = $request->boolean('force_sync', false);
        if (! $forceSync) {
            $devolution = Devolution::with('details')
                ->forUser(auth()->user())
                ->findOrFail($id);

            if (! auth()->user()->canManageEntityDevolutions((int) $devolution->entity_id)) {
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

            if (! auth()->user()->canManageEntityDevolutions((int) $devolution->entity_id)) {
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

        if (! auth()->user()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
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

        $user = auth()->user();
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
        if (! auth()->user()->canAccessEntity((int) $entityId)
            || ! auth()->user()->canViewDevolutionForEntity((int) $entityId)) {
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
        if (! auth()->user()->canAccessEntity((int) $entityId)
            || ! auth()->user()->canViewDevolutionForEntity((int) $entityId)) {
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

        if (! auth()->user()->canAccessSeller((int) $sellerId)) {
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

        if (! auth()->user()->canAccessEntity((int) $entityId)
            || ! auth()->user()->canViewDevolutionForEntity((int) $entityId)) {
            return response()->json([
                'success' => true,
                'sets' => collect(),
            ]);
        }

        // Solo sets FÍSICOS (asignación: no se asignan sets digitales; los digitales se venden en pool por entidad)
        $sets = Set::with(['reserve.lottery:id,name'])
            ->forUser(auth()->user())
            ->where('entity_id', $entityId)
            ->where('sets.physical_participations', '>', 0)
            ->whereHas('reserve', function($query) use ($lotteryId) {
                $query->where('lottery_id', $lotteryId);
            })
            ->whereHas('participations', function($query) {
                $query->whereIn('status', ['disponible', 'asignada'])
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

        if (! auth()->user()->canAccessEntity((int) $entityId)
            || ! auth()->user()->canViewDevolutionForEntity((int) $entityId)) {
            return response()->json(['success' => true, 'reserves' => []]);
        }

        if ($sellerId && !auth()->user()->canAccessSeller((int) $sellerId)) {
            return response()->json(['success' => true, 'reserves' => []]);
        }

        $reservesQuery = Reserve::forUser(auth()->user())
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->whereHas('sets', function ($q) use ($sellerId) {
                $q->whereHas('participations', function ($p) use ($sellerId) {
                    $p->whereIn('status', ['disponible', 'asignada'])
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

            return [
                'id' => (int) $anchor->id,
                'reservation_numbers' => $nums,
                'display_label' => $label,
                'pool_count' => $poolCount,
                'sibling_ids' => $ids,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'reserves' => $reserves,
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

        if (! auth()->user()->canViewDevolutionForEntity((int) $reserve->entity_id)) {
            return response()->json(['success' => true, 'available_ranges' => []]);
        }

        if ($sellerId && !auth()->user()->canAccessSeller((int) $sellerId)) {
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

        if (! auth()->user()->canAccessSeller((int) $sellerId)) {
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

        $user = auth()->user();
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

        if (!empty($data['seller_id']) && !auth()->user()->canAccessSeller((int) $data['seller_id'])) {
            return response()->json([
                'success' => true,
                'participations' => collect()
            ]);
        }

        if (! empty($data['entity_id']) && (! auth()->user()->canAccessEntity((int) $data['entity_id'])
            || ! auth()->user()->canManageEntityDevolutions((int) $data['entity_id']))) {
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
            if (! auth()->user()->canManageEntityDevolutions((int) $setForPerm->entity_id)) {
                return response()->json(['success' => true, 'participations' => collect()]);
            }
        }
        if (! empty($data['reserve_id'])) {
            $reserveForPerm = Reserve::forUser(auth()->user())->findOrFail($data['reserve_id']);
            if (! auth()->user()->canManageEntityDevolutions((int) $reserveForPerm->entity_id)) {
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
        $user = auth()->user();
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

        if (! auth()->user()->canManageEntityDevolutions((int) $set->entity_id)) {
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

        if ($entityId && (! auth()->user()->canAccessEntity((int) $entityId)
            || ! auth()->user()->canViewDevolutionForEntity((int) $entityId))) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para consultar esta entidad',
            ], 403);
        }

        \Log::info('=== LIQUIDATION SUMMARY REQUEST ===');
        \Log::info('Entity ID:', [$entityId]);
        \Log::info('Lottery ID:', [$lotteryId]);
        \Log::info('Set ID:', [$setId]);
        \Log::info('Reserve ID:', [$reserveId]);
        \Log::info('Selected Participations:', $selectedParticipations);

        // Sin participaciones seleccionadas pero con reserve_id: resumen del pool de inventario (hermanas incluidas)
        if (empty($selectedParticipations) && $reserveId) {
            $reserve = Reserve::forUser(auth()->user())->find($reserveId);
            if (! $reserve || $reserve->lottery_id != $lotteryId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reserva no encontrada o no coincide con el sorteo',
                ], 404);
            }
            if (! auth()->user()->canViewDevolutionForEntity((int) $reserve->entity_id)) {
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

            // Liquidar sin devolver: importe = físicas no devueltas + digitales vendidas × precio por set
            $totalLiquidationReserve = 0.0;
            $setsInReserve = Set::forUser(auth()->user())
                ->whereIn('id', $setIds)
                ->orderBy('set_number')
                ->orderBy('id')
                ->get();
            if ($tipoDevolucion !== 'vendedor') {
                // Entidad→admin: físicas no devueltas (incluye ya vendidas) + digitales SOLO vendidas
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
                    $price = self::administrationLiquidationUnitPrice($set);
                    $totalLiquidationReserve += $count * $price;
                }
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
                    'sold_participations' => $ventasRegistradas,
                    'returned_participations' => $summaryCounts['returned_participations'],
                    'returned_digitales_auto' => $summaryCounts['returned_digitales_auto'],
                    'returned_fisicas_manual' => $summaryCounts['returned_fisicas_manual'],
                    'available_participations' => $summaryCounts['available_participations'],
                    'available_participations_list' => $summaryCounts['available_participations_list'] ?? [],
                    'total_liquidation' => $totalLiquidationReserve,
                    'sets_info' => [],
                ], $this->sellerLiquidationPaymentFields(
                    $tipoDevolucion,
                    $sellerId,
                    $lotteryId,
                    (float) $totalLiquidationReserve,
                    [],
                    $tipoDevolucion === 'vendedor'
                )), $tipoDevolucion, (int) $lotteryId, $setIds),
            ]);
        }

        // Sin participaciones seleccionadas pero con set_id: resumen del set (liquidar sin devolver nada)
        if (empty($selectedParticipations) && $setId) {
            \Log::info('No participations selected but set provided, returning set breakdown for liquidar sin devolver');
            
            $set = Set::forUser(auth()->user())->find($setId);
            if (!$set) {
                \Log::warning("Set not found: $setId");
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

            $summaryCounts = $tipoDevolucion !== 'vendedor'
                ? $this->buildAdministrationSummaryParticipationCounts($baseQuery, [], $devueltas)
                : [
                    'returned_participations' => $devueltas,
                    'available_participations' => $disponibles,
                    'returned_digitales_auto' => 0,
                    'returned_fisicas_manual' => 0,
                ];

            return response()->json([
                'success' => true,
                'summary' => $this->appendSpecialPrizeSummaryFields(array_merge([
                    'total_participations' => $totalInSet,
                    'ventas_registradas' => $ventasRegistradas,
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
                ], $this->sellerLiquidationPaymentFields(
                    $tipoDevolucion,
                    $sellerId,
                    $lotteryId,
                    (float) $totalLiquidation,
                    [],
                    $tipoDevolucion === 'vendedor'
                )), $tipoDevolucion, (int) $lotteryId, [(int) $setId]),
            ]);
        }

        if (empty($selectedParticipations)) {
            \Log::info('No participations and no set selected, returning empty summary');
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
                    $devueltas = (clone $baseQueryReserve)->where('status', 'devuelta')->count();
                    $disponibles = (clone $baseQueryReserve)->whereIn('status', ['disponible', 'asignada'])->count();

                    $participations = Participation::forUser(auth()->user())
                        ->whereIn('id', $selectedParticipations)
                        ->where('status', '!=', 'anulada')
                        ->get();
                    $setIdsFromSelected = $participations->pluck('set_id')->unique()->toArray();
                    $totalLiquidation = 0.0;
                    $totalReturnedThisOp = 0;
                    $totalRemainingWithSeller = 0;
                    $idsToReturn = $participations->pluck('id')->toArray();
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
                            $totalLiquidation += ($toLiquidateFisicas + $digitalesVendidasInSet) * $price;
                        }
                        $totalReturnedThisOp += $returnedInSet;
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
                    return response()->json([
                        'success' => true,
                        'summary' => $this->appendSpecialPrizeSummaryFields(array_merge([
                            'total_participations' => $totalInReserve,
                            'total_fisicas' => $totalFisicas,
                            'total_digitales' => $totalDigitales,
                            'ventas_registradas' => $ventasRegistradas,
                            'sold_participations' => $ventasRegistradas,
                            'returned_participations' => $summaryCounts['returned_participations'],
                            'returned_digitales_auto' => $summaryCounts['returned_digitales_auto'],
                            'returned_fisicas_manual' => $summaryCounts['returned_fisicas_manual'],
                            'available_participations' => $summaryCounts['available_participations'],
                    'available_participations_list' => $summaryCounts['available_participations_list'] ?? [],
                            'total_liquidation' => $totalLiquidation,
                            'sets_info' => [],
                        ], $this->sellerLiquidationPaymentFields(
                            $tipoDevolucion,
                            $sellerId,
                            $lotteryId,
                            (float) $totalLiquidation,
                            $idsToReturn,
                            $tipoDevolucion === 'vendedor'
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
        \Log::info('Found participations (excluding cancelled):', $participations->toArray());
        
        $setIds = $participations->pluck('set_id')->unique()->toArray();
        \Log::info('Unique set IDs:', $setIds);

        $setsInfo = [];
        $totalParticipations = 0;
        $totalSold = 0;
        $totalReturned = 0;
        $totalLiquidation = 0;
        $totalSellerParticipations = 0;   // solo para vendedor: total asignadas al vendedor en el set
        $totalRemainingWithSeller = 0;     // solo para vendedor: las que quedan a liquidar

        foreach ($setIds as $setId) {
            $set = Set::forUser(auth()->user())->find($setId);
            if (!$set) {
                \Log::warning("Set not found: $setId");
                continue;
            }

            \Log::info("Processing set: $setId - " . $set->set_name);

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
                $setLiquidation = ($toLiquidateFisicas + $digitalesVendidasInSet) * $pricePerParticipation;
            }

            \Log::info("Set $setId stats:", [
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

        $summary = $this->appendSpecialPrizeSummaryFields(array_merge([
            'total_participations' => $totalParticipationsDisplay,
            'sold_participations' => $totalSold,
            'ventas_registradas' => $ventasRegistradasDisplay,
            'returned_participations' => $totalReturned,
            'available_participations' => 0,
            'total_liquidation' => $totalLiquidation,
            'sets_info' => $setsInfo,
        ], $this->sellerLiquidationPaymentFields(
            $tipoDevolucion,
            $sellerId,
            $lotteryId,
            (float) $totalLiquidation,
            $participations->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $tipoDevolucion === 'vendedor'
        )), $tipoDevolucion, (int) $lotteryId, $setIds);

        \Log::info('Final summary:', $summary);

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
        $user = auth()->user();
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
        if (! auth()->user()->canViewDevolutionForEntity((int) $devolution->entity_id)) {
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
            if (! auth()->user()->canManageEntityDevolutions((int) $devolution->entity_id)) {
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
            if (! auth()->user()->canManageEntityDevolutions((int) $devolution->entity_id)) {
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

            $devolution = Devolution::forUser(auth()->user())->findOrFail($devolutionId);
            if (! auth()->user()->canManageEntityDevolutions((int) $devolution->entity_id)) {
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
                'message' => 'Pago eliminado correctamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el pago: ' . $e->getMessage()
            ], 500);
        }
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
            \Log::warning('No se pudo enviar el aviso de anulación al gestor', ['entity_id' => $entityId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Un solo push por operación de devolución (evita N avisos en iOS/Android).
     */
    private function notifyDevolutionReturnedBulk(int $entityId, int $devolutionId, string $tipoDevolucion): void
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
            $recipients = collect();
            $manager = $entity?->manager?->user;
            if ($manager) {
                $recipients->push($manager);
            }

            if ($tipoDevolucion === 'vendedor') {
                $sellerId = Devolution::query()->whereKey($devolutionId)->value('seller_id');
                if ($sellerId) {
                    $sellerUser = Seller::with('user.fcmTokens')->find($sellerId)?->user;
                    if ($sellerUser) {
                        $recipients->push($sellerUser);
                    }
                }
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
            \Log::warning('No se pudo enviar el aviso agrupado de devolución', [
                'devolution_id' => $devolutionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Procesar anulación de participaciones
     */
    private function procesarAnulacion(Request $request)
    {
        \Log::info("=== INICIANDO PROCESAMIENTO DE ANULACIÓN ===");

        if ($resp = $this->jsonUnlessDevolutionsWebAccess()) {
            return $resp;
        }

        @set_time_limit(300);

        try {
            DB::beginTransaction();
            \Log::info("Transacción de anulación iniciada");

            $data = $request->validate([
                'entity_id' => 'required|exists:entities,id',
                'lottery_id' => 'required|exists:lotteries,id',
                'set_id' => 'nullable|exists:sets,id',
                'reserve_id' => 'nullable|exists:reserves,id',
                'participations' => 'required|array|min:1',
                'participations.*' => 'integer|exists:participations,id',
                'motivo' => 'required|string|max:500'
            ]);

            if (!auth()->user()->canAccessEntity((int) $data['entity_id'])) {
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
            \Log::info("Creando registro de devolución para anulación", [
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
            
            \Log::info("Devolución creada exitosamente", [
                'devolution_id' => $devolution->id
            ]);

            // Crear detalles de anulación
            \Log::info("Creando detalles de anulación", [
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
            
            \Log::info("Detalles de anulación creados exitosamente");

            DB::commit();

            $this->notifyEntityManagerOfAnnulment((int) $data['entity_id'], $participations->count(), $data['motivo']);
            
            \Log::info("=== TRANSACCIÓN DE ANULACIÓN CONFIRMADA EXITOSAMENTE ===", [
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
            \Log::error('Error en anulación de participaciones', [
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

    protected function validateAdministrationLiquidationLegalRequirements(Request $request): ?JsonResponse
    {
        $soloDevolucion = filter_var($request->input('solo_devolucion', false), FILTER_VALIDATE_BOOLEAN);
        $tipo = (string) $request->input('tipo_devolucion', 'administracion');
        if ($tipo === 'anulacion' || $tipo === 'vendedor' || $soloDevolucion) {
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
