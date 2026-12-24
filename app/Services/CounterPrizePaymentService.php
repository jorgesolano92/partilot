<?php

namespace App\Services;

use App\Models\AdministrationLotteryScrutiny;
use App\Models\DesignFormat;
use App\Models\EntityCounterPayment;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\Participation;
use App\Models\ParticipationCollectionItem;
use App\Models\ParticipationDonation;
use App\Models\Reserve;
use App\Models\ScrutinyDetailedResult;
use App\Models\Set;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CounterPrizePaymentService
{
    public function __construct(
        private readonly PrizeFundsReconciliationService $reconciliation
    ) {}

    /**
     * Settings presenciales accesibles según rol (Entidad o SuperAdmin).
     *
     * @return Collection<int, EntityLotteryPrizeSetting>
     */
    public function listPresencialSettingsForUser(\App\Models\User $user): Collection
    {
        $query = EntityLotteryPrizeSetting::query()
            ->with(['entity', 'lottery'])
            ->orderByDesc('updated_at');

        if (! $user->isSuperAdmin()) {
            $entityIds = $user->accessibleEntityIds();
            if ($entityIds === []) {
                return collect();
            }
            $query->whereIn('entity_id', $entityIds);
        }

        $prizeService = app(EntityLotteryPrizePaymentService::class);

        return $query->get()->filter(function (EntityLotteryPrizeSetting $setting) use ($prizeService) {
            if ($setting->isModePresencial()) {
                return true;
            }

            return $prizeService->hasHighDecimoPrizeForEntityLottery(
                (int) $setting->entity_id,
                (int) $setting->lottery_id
            );
        })->values();
    }

    /**
     * Indica si alguna de las entidades tiene acceso a Pago Ventanilla (modo presencial o premio superior > 2.000 €/décimo).
     *
     * @param  array<int, int>  $entityIds
     */
    public function hasCounterAccessForEntities(array $entityIds): bool
    {
        if ($entityIds === []) {
            return false;
        }

        $settings = EntityLotteryPrizeSetting::query()
            ->whereIn('entity_id', $entityIds)
            ->get(['id', 'entity_id', 'lottery_id', 'prize_payment_mode']);

        if ($settings->contains(fn (EntityLotteryPrizeSetting $s) => $s->isModePresencial())) {
            return true;
        }

        $prizeService = app(EntityLotteryPrizePaymentService::class);
        foreach ($settings as $setting) {
            if ($prizeService->hasHighDecimoPrizeForEntityLottery((int) $setting->entity_id, (int) $setting->lottery_id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lista grupos (Sorteo + Número) para el selector de Pago Ventanilla.
     * Dos reservas del mismo número en el mismo sorteo se unifican; números distintos van por separado.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function listPresencialGroupsForUser(\App\Models\User $user, bool $includeClosed = false): Collection
    {
        $settings = $this->listPresencialSettingsForUser($user);
        $groups = collect();

        foreach ($settings as $setting) {
            $setting->loadMissing(['entity', 'lottery']);
            $drawDate = $setting->lottery?->draw_date;
            $expiryDate = $drawDate ? $drawDate->copy()->addMonths(3) : null;
            $isExpired = $expiryDate ? $expiryDate->isPast() : false;
            $isClosed = ($setting->settlement_status === 'paid') || $isExpired;

            if (! $includeClosed && $isClosed) {
                continue;
            }

            $reserves = Reserve::query()
                ->where('entity_id', $setting->entity_id)
                ->where('lottery_id', $setting->lottery_id)
                ->get(['id', 'reservation_numbers']);

            $byNumberKey = [];
            foreach ($reserves as $reserve) {
                $nums = is_array($reserve->reservation_numbers) ? $reserve->reservation_numbers : [];
                $numKey = Set::normalizeReservationNumbersKey($nums);
                if ($numKey === '') {
                    $numKey = 'id:'.$reserve->id;
                }
                if (! isset($byNumberKey[$numKey])) {
                    $cleanNums = array_values(array_filter(array_map(fn ($n) => trim((string) $n), $nums)));
                    $byNumberKey[$numKey] = [
                        'reserve_ids' => [],
                        'numbers' => $cleanNums,
                    ];
                }
                $byNumberKey[$numKey]['reserve_ids'][] = (int) $reserve->id;
            }

            if ($byNumberKey === []) {
                $groups->push([
                    'group_key' => $setting->id.':all',
                    'setting' => $setting,
                    'setting_id' => (int) $setting->id,
                    'num_key' => 'all',
                    'reserve_ids' => [],
                    'numbers_label' => '—',
                    'label' => ($setting->entity?->name ?? 'Entidad').' · '.($setting->lottery?->displayLabel() ?? 'Sorteo'),
                    'is_closed' => $isClosed,
                ]);
                continue;
            }

            foreach ($byNumberKey as $numKey => $info) {
                $reserveIds = array_values(array_unique($info['reserve_ids']));
                sort($reserveIds);
                $numbersLabel = $info['numbers'] !== [] ? implode(' · ', $info['numbers']) : 'Sin número';

                $groups->push([
                    'group_key' => $setting->id.':'.$numKey,
                    'setting' => $setting,
                    'setting_id' => (int) $setting->id,
                    'num_key' => $numKey,
                    'reserve_ids' => $reserveIds,
                    'numbers_label' => $numbersLabel,
                    'label' => ($setting->entity?->name ?? 'Entidad')
                        .' · '.($setting->lottery?->displayLabel() ?? 'Sorteo')
                        .' · Nº '.$numbersLabel
                        .($isClosed ? ' (Finalizado)' : ''),
                    'is_closed' => $isClosed,
                ]);
            }
        }

        return $groups->values();
    }

    /**
     * Devuelve el resumen operativo (cabecera limpia) y el Resumen General (Físicas vs. Digitales)
     * para un grupo concreto (Entidad + Sorteo + Número).
     *
     * @param  array<int, int>|null  $reserveIdsFilter
     * @return array<string, mixed>
     */
    public function buildDashboardData(
        EntityLotteryPrizeSetting $setting,
        ?array $reserveIdsFilter = null,
        bool $isReadOnly = false
    ): array {
        $setting->loadMissing(['entity.administration', 'lottery']);
        $entityId = (int) $setting->entity_id;
        $lotteryId = (int) $setting->lottery_id;

        $reservesQuery = Reserve::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId);

        if ($reserveIdsFilter !== null && $reserveIdsFilter !== []) {
            $reservesQuery->whereIn('id', $reserveIdsFilter);
        }

        $reserves = $reservesQuery->get(['id', 'reservation_numbers']);
        $reserveIds = $reserves->pluck('id')->all();

        $numbers = $reserves
            ->flatMap(fn ($r) => is_array($r->reservation_numbers) ? $r->reservation_numbers : [])
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $sets = $reserveIds !== []
            ? Set::query()->whereIn('reserve_id', $reserveIds)->get()
            : collect();
        $setIds = $sets->pluck('id')->all();

        $playedAmounts = $sets
            ->map(fn ($s) => round((float) ($s->played_amount ?? 0), 2))
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values()
            ->all();

        $designImageUrl = $this->resolveDesignImageUrl($entityId, $setIds);

        $adminId = $setting->entity?->administration_id;
        $scrutiny = $adminId
            ? AdministrationLotteryScrutiny::query()
                ->where('lottery_id', $lotteryId)
                ->where('administration_id', $adminId)
                ->where('is_saved', true)
                ->first()
            : null;

        $prizePerPartBySet = [];
        if ($scrutiny && $setIds !== []) {
            $scrutinyRows = ScrutinyDetailedResult::query()
                ->where('scrutiny_id', $scrutiny->id)
                ->where('entity_id', $entityId)
                ->whereIn('set_id', $setIds)
                ->where('total_participations', '>', 0)
                ->get();

            foreach ($scrutinyRows as $row) {
                $sid = (int) $row->set_id;
                $prizePerPartBySet[$sid] = round(($prizePerPartBySet[$sid] ?? 0.0) + (float) $row->premio_por_participacion, 2);
            }
        }

        $participations = $setIds !== []
            ? Participation::query()
                ->where('entity_id', $entityId)
                ->whereIn('set_id', $setIds)
                ->get(['id', 'set_id', 'participation_code', 'participation_number', 'status', 'collected_at', 'donated_at'])
            : collect();

        $physTotal = 0;
        $physSold = 0;
        $physReturned = 0;
        $physCancelled = 0;
        $physWinningCount = 0;
        $physTotalPrizeAmount = 0.0;

        $digTotal = 0;
        $digSold = 0;
        $digReturned = 0;
        $digCancelled = 0;
        $digWinningCount = 0;
        $digTotalPrizeAmount = 0.0;

        foreach ($participations as $p) {
            $isDigital = str_starts_with((string) ($p->participation_code ?? ''), '1D/');
            $status = (string) $p->status;
            $isSold = in_array($status, ['vendida', 'pagada'], true);
            $isReturned = $status === 'devuelta';
            $isCancelled = $status === 'anulada';
            $prizeUnit = $prizePerPartBySet[(int) $p->set_id] ?? 0.0;

            if ($isDigital) {
                $digTotal++;
                if ($isSold) {
                    $digSold++;
                    if ($prizeUnit > 0) {
                        $digWinningCount++;
                        $digTotalPrizeAmount += $prizeUnit;
                    }
                } elseif ($isReturned) {
                    $digReturned++;
                } elseif ($isCancelled) {
                    $digCancelled++;
                }
            } else {
                $physTotal++;
                if ($isSold) {
                    $physSold++;
                    if ($prizeUnit > 0) {
                        $physWinningCount++;
                        $physTotalPrizeAmount += $prizeUnit;
                    }
                } elseif ($isReturned) {
                    $physReturned++;
                } elseif ($isCancelled) {
                    $physCancelled++;
                }
            }
        }

        $physTotalPrizeAmount = round($physTotalPrizeAmount, 2);
        $digTotalPrizeAmount = round($digTotalPrizeAmount, 2);

        $counterPaymentsQuery = EntityCounterPayment::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->active();

        if ($setIds !== []) {
            $counterPaymentsQuery->whereHas('participation', fn ($q) => $q->whereIn('set_id', $setIds));
        } else {
            $counterPaymentsQuery->whereRaw('1 = 0');
        }

        $counterPayments = $counterPaymentsQuery
            ->with(['paidByUser:id,name,last_name'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        $physPaidCount = $counterPayments->count();
        $physPaidAmount = round((float) $counterPayments->sum('prize_amount'), 2);
        $physRemainingAmount = max(0.0, round($physTotalPrizeAmount - $physPaidAmount, 2));

        $onlineSummary = $this->reconciliation->buildForSetting($setting, false);
        $digPaidAmount = round((float) ($onlineSummary['total_paid_out'] ?? 0) + (float) ($onlineSummary['donations_amount'] ?? 0), 2);
        $digPaidCount = $this->countOnlinePaidParticipations($entityId, $lotteryId);
        $digRemainingAmount = max(0.0, round($digTotalPrizeAmount - $digPaidAmount, 2));

        $prizeValues = array_values(array_unique(array_filter($prizePerPartBySet, fn ($v) => $v > 0)));
        $prizePerPartLabel = match (count($prizeValues)) {
            0 => '0,00 €',
            1 => number_format($prizeValues[0], 2, ',', '.').' €',
            default => number_format(min($prizeValues), 2, ',', '.').' € – '.number_format(max($prizeValues), 2, ',', '.').' €',
        };

        $playedLabel = match (count($playedAmounts)) {
            0 => '—',
            1 => number_format($playedAmounts[0], 2, ',', '.').' €',
            default => number_format(min($playedAmounts), 2, ',', '.').' € – '.number_format(max($playedAmounts), 2, ',', '.').' €',
        };

        $hasHighDecimoPrize = app(EntityLotteryPrizePaymentService::class)
            ->hasHighDecimoPrizeForEntityLottery($entityId, $lotteryId, $reserveIds !== [] ? $reserveIds : null);

        return [
            'setting' => $setting,
            'is_read_only' => $isReadOnly,
            'has_scrutiny' => (bool) $scrutiny,
            'has_high_decimo_prize' => $hasHighDecimoPrize,
            'is_digital_online_mode' => ! $setting->isModePresencial(),
            'design_image_url' => $designImageUrl,
            'lottery_number_label' => $setting->lottery?->displayLabel() ?? ('Sorteo #'.$lotteryId),
            'numbers_label' => $numbers !== [] ? implode(' · ', $numbers) : '—',
            'played_amount_label' => $playedLabel,
            'prize_per_participation_label' => $prizePerPartLabel,
            'default_set_prefix' => $this->resolveDefaultSetPrefix($sets),
            'set_prefixes' => $sets->pluck('set_number')->filter()->unique()->sort()->map(fn ($n) => $n.'/')->values()->all(),
            'physical_winning_count' => $physWinningCount,
            'physical_paid_count' => $physPaidCount,
            'physical_pending_count' => max(0, $physWinningCount - $physPaidCount),
            'physical_total_prize' => $physTotalPrizeAmount,
            'physical_paid_amount' => $physPaidAmount,
            'physical_remaining_amount' => $physRemainingAmount,
            'counter_payments' => $counterPayments,
            'general_summary' => [
                'phys_total' => $physTotal,
                'dig_total' => $digTotal,
                'total_emitted' => $physTotal + $digTotal,
                'phys_sold' => $physSold,
                'dig_sold' => $digSold,
                'total_sold' => $physSold + $digSold,
                'phys_returned' => $physReturned,
                'dig_returned' => $digReturned,
                'total_returned' => $physReturned + $digReturned,
                'phys_cancelled' => $physCancelled,
                'dig_cancelled' => $digCancelled,
                'total_cancelled' => $physCancelled + $digCancelled,
                'total_prize_all' => round($physTotalPrizeAmount + $digTotalPrizeAmount, 2),
                'phys_total_prize' => $physTotalPrizeAmount,
                'dig_total_prize' => $digTotalPrizeAmount,
                'phys_paid_count' => $physPaidCount,
                'dig_paid_count' => $digPaidCount,
                'phys_paid_amount' => $physPaidAmount,
                'dig_paid_amount' => $digPaidAmount,
                'phys_remaining_amount' => $physRemainingAmount,
                'dig_remaining_amount' => $digRemainingAmount,
            ],
        ];
    }

    /**
     * Valida y resuelve participaciones físicas premiadas (unidad o rango) para añadir a Resumen Pago.
     *
     * @param  array<int, int>|null  $reserveIdsFilter
     * @return array{ok: bool, message?: string, items?: list<array<string, mixed>>}
     */
    public function resolveParticipationsForCounter(
        EntityLotteryPrizeSetting $setting,
        string $prefix,
        ?string $singleCode,
        ?string $rangeFrom,
        ?string $rangeTo,
        ?array $reserveIdsFilter = null
    ): array {
        $setting->loadMissing(['entity', 'lottery']);
        $entityId = (int) $setting->entity_id;
        $lotteryId = (int) $setting->lottery_id;
        $adminId = $setting->entity?->administration_id;

        $scrutiny = $adminId
            ? AdministrationLotteryScrutiny::query()
                ->where('lottery_id', $lotteryId)
                ->where('administration_id', $adminId)
                ->where('is_saved', true)
                ->first()
            : null;

        if (! $scrutiny) {
            return ['ok' => false, 'message' => 'El sorteo aún no tiene escrutinio guardado.'];
        }

        $prizePerPartBySet = [];
        $scrutinyRows = ScrutinyDetailedResult::query()
            ->where('scrutiny_id', $scrutiny->id)
            ->where('entity_id', $entityId)
            ->where('total_participations', '>', 0)
            ->get();
        foreach ($scrutinyRows as $row) {
            $sid = (int) $row->set_id;
            $prizePerPartBySet[$sid] = round(($prizePerPartBySet[$sid] ?? 0.0) + (float) $row->premio_por_participacion, 2);
        }

        $cleanPrefix = trim($prefix);
        if ($cleanPrefix !== '' && ! str_ends_with($cleanPrefix, '/')) {
            $cleanPrefix .= '/';
        }

        $codesToFind = [];
        if (trim((string) $singleCode) !== '') {
            $codesToFind[] = $this->applyPrefix(trim((string) $singleCode), $cleanPrefix);
        } elseif (trim((string) $rangeFrom) !== '' && trim((string) $rangeTo) !== '') {
            $fromFull = $this->applyPrefix(trim((string) $rangeFrom), $cleanPrefix);
            $toFull = $this->applyPrefix(trim((string) $rangeTo), $cleanPrefix);

            if (! preg_match('/^(.+\/)?(\d+)$/', $fromFull, $m1) || ! preg_match('/^(.+\/)?(\d+)$/', $toFull, $m2)) {
                return ['ok' => false, 'message' => 'El rango debe tener formato numérico válido (ej. 0001 o 1/0001).'];
            }
            if (($m1[1] ?? '') !== ($m2[1] ?? '')) {
                return ['ok' => false, 'message' => 'El prefijo de Desde y Hasta debe coincidir.'];
            }
            $n1 = (int) $m1[2];
            $n2 = (int) $m2[2];
            if ($n2 < $n1) {
                return ['ok' => false, 'message' => 'El número Hasta no puede ser menor que Desde.'];
            }
            if (($n2 - $n1 + 1) > 500) {
                return ['ok' => false, 'message' => 'Por seguridad, asigna rangos de hasta 500 participaciones por bloque.'];
            }
            $padLen = max(strlen($m1[2]), strlen($m2[2]));
            $pPrefix = $m1[1] ?? '';
            for ($n = $n1; $n <= $n2; $n++) {
                $codesToFind[] = $pPrefix.str_pad((string) $n, $padLen, '0', STR_PAD_LEFT);
            }
        } else {
            return ['ok' => false, 'message' => 'Indica una participación o un rango Desde / Hasta.'];
        }

        $setsQuery = Set::query()
            ->where('entity_id', $entityId)
            ->whereHas('reserve', fn ($q) => $q->where('lottery_id', $lotteryId));

        if ($reserveIdsFilter !== null && $reserveIdsFilter !== []) {
            $setsQuery->whereIn('reserve_id', $reserveIdsFilter);
        }

        $setIds = $setsQuery->pluck('id')->all();

        if ($setIds === []) {
            return ['ok' => false, 'message' => 'No hay sets asociados a esta reserva y sorteo.'];
        }

        $participations = Participation::query()
            ->where('entity_id', $entityId)
            ->whereIn('set_id', $setIds)
            ->whereIn('participation_code', $codesToFind)
            ->get()
            ->keyBy('participation_code');

        if ($participations->isEmpty()) {
            return ['ok' => false, 'message' => 'No se encontraron participaciones con esa numeración en esta reserva/sorteo.'];
        }

        $alreadyPaidIds = EntityCounterPayment::query()
            ->whereIn('participation_id', $participations->pluck('id')->all())
            ->active()
            ->pluck('participation_id')
            ->flip();

        $items = [];
        $errors = [];

        foreach ($codesToFind as $code) {
            /** @var Participation|null $p */
            $p = $participations->get($code);
            if (! $p) {
                $errors[] = "{$code}: no existe en esta reserva";
                continue;
            }
            if (str_starts_with((string) $p->participation_code, '1D/')) {
                $errors[] = "{$code}: es participación digital (se cobra vía PARTILOT)";
                continue;
            }
            if (! in_array((string) $p->status, ['vendida', 'pagada'], true)) {
                $errors[] = "{$code}: estado actual «{$p->status}» (no vendida)";
                continue;
            }
            if ($alreadyPaidIds->has($p->id)) {
                $errors[] = "{$code}: ya fue pagada en ventanilla";
                continue;
            }
            if ($p->collected_at !== null || $p->donated_at !== null) {
                $errors[] = "{$code}: ya consta como cobrada o donada";
                continue;
            }
            $prize = round((float) ($prizePerPartBySet[(int) $p->set_id] ?? 0), 2);
            if ($prize <= 0) {
                $errors[] = "{$code}: no tiene premio asignado en el escrutinio";
                continue;
            }

            $items[] = [
                'participation_id' => (int) $p->id,
                'participation_code' => (string) $p->participation_code,
                'prize_amount' => $prize,
                'timestamp_label' => now()->format('d/m/y - H:i').'h',
            ];
        }

        if ($items === []) {
            return [
                'ok' => false,
                'message' => implode(' · ', array_slice($errors, 0, 4)),
            ];
        }

        return [
            'ok' => true,
            'items' => $items,
            'warnings' => array_slice($errors, 0, 5),
        ];
    }

    /**
     * Valida y resuelve una participación digital con premio superior (> 2.000 €/décimo)
     * mediante su código QR o código numérico justificativo.
     *
     * @param  array<int, int>|null  $reserveIdsFilter
     * @return array{ok: bool, message?: string, item?: array<string, mixed>}
     */
    public function resolveHighPrizeDigitalCode(
        EntityLotteryPrizeSetting $setting,
        string $rawCode,
        ?array $reserveIdsFilter = null
    ): array {
        $setting->loadMissing(['entity', 'lottery']);
        $entityId = (int) $setting->entity_id;
        $lotteryId = (int) $setting->lottery_id;
        $prizeService = app(EntityLotteryPrizePaymentService::class);

        if (! $prizeService->hasHighDecimoPrizeForEntityLottery($entityId, $lotteryId, $reserveIdsFilter)) {
            return ['ok' => false, 'message' => 'Este sorteo no tiene premios superiores a 2.000 €/décimo.'];
        }

        $p = $prizeService->resolveParticipationFromHighPrizeCode($rawCode);
        if (! $p) {
            return ['ok' => false, 'message' => 'El código QR o código numérico no es válido.'];
        }

        if ((int) $p->entity_id !== $entityId) {
            return ['ok' => false, 'message' => 'Esta participación pertenece a otra entidad.'];
        }

        $p->loadMissing(['set.reserve']);
        if ((int) ($p->set?->reserve?->lottery_id ?? 0) !== $lotteryId) {
            return ['ok' => false, 'message' => 'Esta participación pertenece a otro sorteo.'];
        }

        if ($reserveIdsFilter !== null && $reserveIdsFilter !== [] && ! in_array((int) ($p->set?->reserve_id ?? 0), $reserveIdsFilter, true)) {
            return ['ok' => false, 'message' => 'Esta participación pertenece a otra reserva o número.'];
        }

        if (! $p->requiresOnlinePrizeCollection()) {
            return ['ok' => false, 'message' => 'Este código solo aplica a participaciones digitales.'];
        }

        if (! in_array((string) $p->status, ['vendida', 'pagada'], true)) {
            return ['ok' => false, 'message' => "La participación no está vendida (estado actual: {$p->status})."];
        }

        $alreadyPaid = EntityCounterPayment::query()
            ->where('participation_id', $p->id)
            ->active()
            ->exists();

        if ($alreadyPaid || $p->collected_at !== null || $p->donated_at !== null) {
            return ['ok' => false, 'message' => 'Esta participación digital ya consta como pagada o gestionada.'];
        }

        if (! $prizeService->exceedsOnlineDecimoThreshold($p)) {
            return ['ok' => false, 'message' => 'Esta participación no supera los 2.000 €/décimo y debe gestionarse online.'];
        }

        $adminId = $setting->entity?->administration_id;
        $scrutiny = $adminId
            ? AdministrationLotteryScrutiny::query()
                ->where('lottery_id', $lotteryId)
                ->where('administration_id', $adminId)
                ->where('is_saved', true)
                ->first()
            : null;

        if (! $scrutiny) {
            return ['ok' => false, 'message' => 'El sorteo aún no tiene escrutinio guardado.'];
        }

        $prize = round((float) ScrutinyDetailedResult::query()
            ->where('scrutiny_id', $scrutiny->id)
            ->where('entity_id', $entityId)
            ->where('set_id', (int) $p->set_id)
            ->where('total_participations', '>', 0)
            ->sum('premio_por_participacion'), 2);

        if ($prize <= 0) {
            return ['ok' => false, 'message' => 'La participación no tiene premio asignado en el escrutinio.'];
        }

        return [
            'ok' => true,
            'item' => [
                'participation_id' => (int) $p->id,
                'participation_code' => (string) $p->participation_code,
                'prize_amount' => $prize,
                'is_digital' => true,
                'justification_code' => $prizeService->highPrizeJustificationCode($p),
                'timestamp_label' => now()->format('d/m/y - H:i').'h',
            ],
        ];
    }

    /**
     * Registra el pago presencial en ventanilla (aislado de PARTILOT online).
     *
     * @param  array<int, int>  $participationIds
     * @param  array<int, int>|null  $reserveIdsFilter
     * @return array{ok: bool, count: int, total_amount: float, message?: string}
     */
    public function payParticipations(
        EntityLotteryPrizeSetting $setting,
        array $participationIds,
        int $userId,
        ?array $reserveIdsFilter = null
    ): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $participationIds))));
        if ($ids === []) {
            return ['ok' => false, 'count' => 0, 'total_amount' => 0.0, 'message' => 'No hay participaciones seleccionadas.'];
        }

        $setting->loadMissing(['entity']);
        $entityId = (int) $setting->entity_id;
        $lotteryId = (int) $setting->lottery_id;
        $adminId = $setting->entity?->administration_id;

        $scrutiny = $adminId
            ? AdministrationLotteryScrutiny::query()
                ->where('lottery_id', $lotteryId)
                ->where('administration_id', $adminId)
                ->where('is_saved', true)
                ->first()
            : null;

        if (! $scrutiny) {
            return ['ok' => false, 'count' => 0, 'total_amount' => 0.0, 'message' => 'El sorteo no tiene escrutinio guardado.'];
        }

        $prizePerPartBySet = [];
        $scrutinyRows = ScrutinyDetailedResult::query()
            ->where('scrutiny_id', $scrutiny->id)
            ->where('entity_id', $entityId)
            ->where('total_participations', '>', 0)
            ->get();
        foreach ($scrutinyRows as $row) {
            $sid = (int) $row->set_id;
            $prizePerPartBySet[$sid] = round(($prizePerPartBySet[$sid] ?? 0.0) + (float) $row->premio_por_participacion, 2);
        }

        return DB::transaction(function () use ($ids, $entityId, $lotteryId, $prizePerPartBySet, $userId, $reserveIdsFilter) {
            $query = Participation::query()
                ->where('entity_id', $entityId)
                ->whereIn('id', $ids)
                ->whereHas('set.reserve', function ($q) use ($lotteryId, $reserveIdsFilter) {
                    $q->where('lottery_id', $lotteryId);
                    if ($reserveIdsFilter !== null && $reserveIdsFilter !== []) {
                        $q->whereIn('id', $reserveIdsFilter);
                    }
                });

            $participations = $query->lockForUpdate()->get();

            $alreadyPaid = EntityCounterPayment::query()
                ->whereIn('participation_id', $ids)
                ->active()
                ->pluck('participation_id')
                ->flip();

            $paidCount = 0;
            $paidTotal = 0.0;
            $now = now();

            $prizeService = app(EntityLotteryPrizePaymentService::class);
            foreach ($participations as $p) {
                $isDigital = $p->requiresOnlinePrizeCollection();
                if ($isDigital && ! $prizeService->exceedsOnlineDecimoThreshold($p)) {
                    continue;
                }
                if (! in_array((string) $p->status, ['vendida', 'pagada'], true)) {
                    continue;
                }
                if ($alreadyPaid->has($p->id) || $p->collected_at !== null || $p->donated_at !== null) {
                    continue;
                }
                $prize = round((float) ($prizePerPartBySet[(int) $p->set_id] ?? 0), 2);
                if ($prize <= 0) {
                    continue;
                }

                EntityCounterPayment::query()->create([
                    'entity_id' => $entityId,
                    'lottery_id' => $lotteryId,
                    'participation_id' => $p->id,
                    'participation_code' => (string) $p->participation_code,
                    'control_number' => sprintf('VP-%d-%d-%06d', $lotteryId, $entityId, $p->id),
                    'security_code' => strtoupper(Str::random(8)),
                    'prize_amount' => $prize,
                    'paid_by_user_id' => $userId,
                    'paid_at' => $now,
                ]);

                $p->collected_at = $now;
                $p->save();

                $paidCount++;
                $paidTotal = round($paidTotal + $prize, 2);
            }

            if ($paidCount === 0) {
                return [
                    'ok' => false,
                    'count' => 0,
                    'total_amount' => 0.0,
                    'message' => 'Ninguna de las participaciones seleccionadas pudo pagarse (ya cobradas, digitales o sin premio).',
                ];
            }

            return [
                'ok' => true,
                'count' => $paidCount,
                'total_amount' => $paidTotal,
            ];
        });
    }

    public function cancelPayment(EntityCounterPayment $payment, int $userId): void
    {
        DB::transaction(function () use ($payment, $userId) {
            if ($payment->cancelled_at !== null) {
                return;
            }
            $payment->cancelled_at = now();
            $payment->cancelled_by_user_id = $userId;
            $payment->save();

            $p = Participation::query()->lockForUpdate()->find($payment->participation_id);
            if ($p && $p->collected_at !== null) {
                $hasOnlineCollection = ParticipationCollectionItem::query()
                    ->where('participation_id', $p->id)
                    ->exists();
                if (! $hasOnlineCollection) {
                    $p->collected_at = null;
                    $p->save();
                }
            }
        });
    }

    private function applyPrefix(string $raw, string $cleanPrefix): string
    {
        if (str_contains($raw, '/') || $cleanPrefix === '') {
            return $raw;
        }

        return $cleanPrefix.$raw;
    }

    /**
     * @param  Collection<int, Set>  $sets
     */
    private function resolveDefaultSetPrefix(Collection $sets): string
    {
        $first = $sets->sortBy('set_number')->first();
        if ($first && $first->set_number) {
            return $first->set_number.'/';
        }

        return '1/';
    }

    /**
     * @param  array<int, int>  $setIds
     */
    private function resolveDesignImageUrl(int $entityId, array $setIds): ?string
    {
        if ($setIds === []) {
            return null;
        }

        $design = DesignFormat::query()
            ->where('entity_id', $entityId)
            ->whereIn('set_id', $setIds)
            ->orderByDesc('id')
            ->first();

        if (! $design) {
            return null;
        }

        $path = $design->snapshot_path ?: $design->front_image_path ?: $design->preview_image_path ?? null;
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http')) {
            return $path;
        }

        $clean = ltrim($path, '/');
        if (str_starts_with($clean, 'storage/') || str_starts_with($clean, 'uploads/')) {
            return asset($clean);
        }

        return asset('storage/'.$clean);
    }

    private function countOnlinePaidParticipations(int $entityId, int $lotteryId): int
    {
        $collectedCount = ParticipationCollectionItem::query()
            ->where('entity_id', $entityId)
            ->whereHas('participation.set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->distinct('participation_id')
            ->count('participation_id');

        $donatedIds = ParticipationDonation::query()
            ->where('entity_id', $entityId)
            ->whereHas('participations.set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->count();

        return $collectedCount + $donatedIds;
    }
}
