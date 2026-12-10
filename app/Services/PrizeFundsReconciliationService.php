<?php

namespace App\Services;

use App\Models\EntityLotteryPrizeSetting;
use App\Models\ParticipationCollection;
use App\Models\ParticipationCollectionItem;
use App\Models\ParticipationDonation;
use App\Models\PaymentOperationAuditLog;
use Illuminate\Support\Collection;

class PrizeFundsReconciliationService
{
    /**
     * Conciliación completa de fondos de premios para una combinación Entidad + Sorteo.
     *
     * @return array<string, mixed>
     */
    public function buildForSetting(EntityLotteryPrizeSetting $setting, bool $includeMovements = true): array
    {
        $setting->loadMissing(['entity.administration', 'lottery']);

        $entityId = (int) $setting->entity_id;
        $lotteryId = (int) $setting->lottery_id;

        // 1. Transferencias (ParticipationCollection) filtradas a los ítems de esta entidad + sorteo
        $collectionItems = ParticipationCollectionItem::query()
            ->where('entity_id', $entityId)
            ->whereHas('participation.set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->with(['collection.user', 'participation:id,participation_code,participation_number'])
            ->get();

        $collectionsById = $collectionItems->groupBy('collection_id');

        $transfersPaidAmount = 0.0;
        $transfersPaidCount = 0;
        $transfersVerifiedAmount = 0.0;
        $transfersVerifiedCount = 0;
        $transfersPendingEmailAmount = 0.0;
        $transfersPendingEmailCount = 0;
        $transfersTotalCount = 0;
        $transferRows = [];

        $collectionIds = $collectionsById->keys()->map(fn ($id) => (int) $id)->all();
        $collectionAudits = $includeMovements && $collectionIds !== []
            ? PaymentOperationAuditLog::query()
                ->where('reference_type', 'participation_collection')
                ->whereIn('reference_id', $collectionIds)
                ->orderByDesc('id')
                ->get()
                ->groupBy('reference_id')
            : collect();

        foreach ($collectionsById as $collectionId => $items) {
            /** @var ParticipationCollection|null $col */
            $col = $items->first()?->collection;
            if (! $col) {
                continue;
            }

            $amountForSetting = round((float) $items->sum('amount'), 2);
            $transfersTotalCount++;

            if ($col->status === ParticipationCollection::STATUS_PAID) {
                $transfersPaidAmount += $amountForSetting;
                $transfersPaidCount++;
            } elseif ($col->status === ParticipationCollection::STATUS_VERIFIED) {
                $transfersVerifiedAmount += $amountForSetting;
                $transfersVerifiedCount++;
            } elseif ($col->status === ParticipationCollection::STATUS_PENDING_VERIFICATION) {
                $transfersPendingEmailAmount += $amountForSetting;
                $transfersPendingEmailCount++;
            }

            if ($includeMovements) {
                $audit = $collectionAudits->get($col->id)?->first();
                $ibanClean = preg_replace('/\s+/', '', (string) ($col->iban ?? ''));
                $ibanMasked = $ibanClean !== '' ? ('****'.substr($ibanClean, -4)) : '—';

                $transferRows[] = [
                    'id' => (int) $col->id,
                    'user_id' => (int) ($col->user_id ?? 0),
                    'user_name' => trim((string) ($col->nombre.' '.$col->apellidos)) ?: ($col->user?->name ?? 'Usuario'),
                    'user_email' => $col->user?->email ?? '—',
                    'nif' => $col->nif ?? '—',
                    'iban_masked' => $ibanMasked,
                    'amount' => $amountForSetting,
                    'status' => $col->status,
                    'status_label' => $col->statusLabel(),
                    'requested_at' => $col->created_at?->format('d/m/Y H:i:s') ?? '—',
                    'verified_at' => $col->verified_at?->format('d/m/Y H:i:s') ?? '—',
                    'ip_address' => $audit?->ip_address ?? '—',
                    'user_agent' => $this->shortUserAgent($audit?->user_agent),
                    'participations' => $items->map(fn ($it) => $it->participation?->participation_code ?: ('#'.$it->participation_id))->filter()->values()->all(),
                ];
            }
        }

        // 2. Donaciones y códigos de recarga de esta entidad + sorteo
        $donations = ParticipationDonation::query()
            ->forEntity($entityId)
            ->whereHas('items.participation.set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->with(['user', 'items.participation:id,participation_code,participation_number'])
            ->orderByDesc('donated_at')
            ->get();

        $donationIds = $donations->pluck('id')->map(fn ($id) => (int) $id)->all();
        $donationAudits = $includeMovements && $donationIds !== []
            ? PaymentOperationAuditLog::query()
                ->where('operation_type', PaymentOperationAuditLog::OP_DONATION)
                ->whereIn('reference_id', $donationIds)
                ->orderByDesc('id')
                ->get()
                ->groupBy('reference_id')
            : collect();

        $codesCount = 0;
        $codesAmount = 0.0;
        $codeRows = [];

        $donationsCount = 0;
        $donationsAmount = 0.0;
        $donationRows = [];

        foreach ($donations as $don) {
            $audit = $includeMovements ? $donationAudits->get($don->id)?->first() : null;
            $codes = $don->items->map(fn ($it) => $it->participation?->participation_code ?: ('#'.$it->participation_id))->filter()->values()->all();
            $userName = trim((string) ($don->nombre.' '.$don->apellidos)) ?: ($don->user?->name ?? 'Usuario');
            $userEmail = $don->user?->email ?? '—';
            $when = ($don->donated_at ?? $don->created_at)?->format('d/m/Y H:i:s') ?? '—';

            $impCodigo = round((float) ($don->importe_codigo ?? 0), 2);
            if ($impCodigo > 0.0) {
                $codesCount++;
                $codesAmount += $impCodigo;
                if ($includeMovements) {
                    $codeRows[] = [
                        'id' => (int) $don->id,
                        'user_id' => (int) ($don->user_id ?? 0),
                        'user_name' => $userName,
                        'user_email' => $userEmail,
                        'nif' => $don->nif ?? '—',
                        'codigo_recarga' => $don->codigo_recarga ?: ($don->is_orphan_code ? 'Pendiente (huérfano)' : '—'),
                        'amount' => $impCodigo,
                        'when' => $when,
                        'ip_address' => $audit?->ip_address ?? '—',
                        'user_agent' => $this->shortUserAgent($audit?->user_agent),
                        'participations' => $codes,
                    ];
                }
            }

            $impDonacion = round((float) ($don->importe_donacion ?? 0), 2);
            if ($impDonacion > 0.0) {
                $donationsCount++;
                $donationsAmount += $impDonacion;
                if ($includeMovements) {
                    $donationRows[] = [
                        'id' => (int) $don->id,
                        'user_id' => (int) ($don->user_id ?? 0),
                        'user_name' => $don->anonima ? ($userName.' (Anónima)') : $userName,
                        'user_email' => $userEmail,
                        'nif' => $don->nif ?? '—',
                        'amount' => $impDonacion,
                        'certificado_fiscal' => (bool) $don->certificado_fiscal,
                        'when' => $when,
                        'ip_address' => $audit?->ip_address ?? '—',
                        'user_agent' => $this->shortUserAgent($audit?->user_agent),
                        'participations' => $codes,
                    ];
                }
            }
        }

        // 3. Conciliación contable y cálculo final a devolver a la entidad (caducidad 3 meses)
        $transfersPaidAmount = round($transfersPaidAmount, 2);
        $transfersVerifiedAmount = round($transfersVerifiedAmount, 2);
        $transfersPendingEmailAmount = round($transfersPendingEmailAmount, 2);
        $transfersCommittedAmount = round($transfersPaidAmount + $transfersVerifiedAmount, 2);
        $codesAmount = round($codesAmount, 2);
        $donationsAmount = round($donationsAmount, 2);

        $currentBalanceDb = round((float) ($setting->funds_deposited_amount ?? 0), 2);
        $initialDepositedAmount = round($currentBalanceDb + $transfersCommittedAmount, 2);
        $totalPaidOut = round($transfersCommittedAmount + $codesAmount, 2);
        $remainingUnclaimed = max(0.0, round($initialDepositedAmount - $totalPaidOut - $donationsAmount, 2));
        $totalToReturnToEntity = round($remainingUnclaimed + $donationsAmount, 2);

        $drawDate = $setting->lottery?->draw_date;
        $expiryDate = $drawDate ? $drawDate->copy()->addMonths(3) : null;
        $isExpiredForSettlement = $expiryDate ? $expiryDate->isPast() : false;

        usort($transferRows, fn ($a, $b) => $b['id'] <=> $a['id']);

        return [
            'setting' => $setting,
            'entity_name' => $setting->entity?->name ?? ('Entidad #'.$entityId),
            'administration_name' => $setting->entity?->administration?->name ?? '—',
            'lottery_name' => $setting->lottery?->displayLabel() ?? ('Sorteo #'.$lotteryId),
            'draw_date_label' => $drawDate ? $drawDate->format('d/m/Y') : '—',
            'expiry_date_label' => $expiryDate ? $expiryDate->format('d/m/Y') : '—',
            'is_expired_for_settlement' => $isExpiredForSettlement,
            'mode_label' => $setting->modeLabel(),
            'funds_required_amount' => round((float) ($setting->funds_required_amount ?? 0), 2),
            'initial_deposited_amount' => $initialDepositedAmount,
            'transfers_total_count' => $transfersTotalCount,
            'transfers_paid_count' => $transfersPaidCount,
            'transfers_paid_amount' => $transfersPaidAmount,
            'transfers_verified_count' => $transfersVerifiedCount,
            'transfers_verified_amount' => $transfersVerifiedAmount,
            'transfers_pending_email_count' => $transfersPendingEmailCount,
            'transfers_pending_email_amount' => $transfersPendingEmailAmount,
            'transfers_committed_amount' => $transfersCommittedAmount,
            'codes_count' => $codesCount,
            'codes_amount' => $codesAmount,
            'donations_count' => $donationsCount,
            'donations_amount' => $donationsAmount,
            'total_paid_out' => $totalPaidOut,
            'remaining_unclaimed' => $remainingUnclaimed,
            'total_to_return_to_entity' => $totalToReturnToEntity,
            'transfer_rows' => $transferRows,
            'code_rows' => $codeRows,
            'donation_rows' => $donationRows,
        ];
    }

    /**
     * Resumen agregado estricto para la vista de la entidad (sin datos personales ni detalle de movimientos).
     *
     * @return array<string, mixed>
     */
    public function buildEntitySummaryForSetting(EntityLotteryPrizeSetting $setting): array
    {
        $full = $this->buildForSetting($setting, false);
        $lifecycle = $this->resolveEntityLifecycleStatus($setting, $full);

        $transfersCount = (int) $full['transfers_paid_count'] + (int) $full['transfers_verified_count'];
        $directPaymentsCount = (int) $full['codes_count'];
        $donationsCount = (int) $full['donations_count'];

        $counterPaidCount = 0;
        $counterPaidAmount = 0.0;
        if ($setting->isModePresencial()) {
            $counterAgg = \App\Models\EntityCounterPayment::query()
                ->where('entity_id', (int) $setting->entity_id)
                ->where('lottery_id', (int) $setting->lottery_id)
                ->active()
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(prize_amount), 0) as total')
                ->first();
            $counterPaidCount = (int) ($counterAgg?->cnt ?? 0);
            $counterPaidAmount = round((float) ($counterAgg?->total ?? 0), 2);
        }

        $isArchived = $lifecycle['code'] === 'paid_completed'
            || (! empty($full['is_expired_for_settlement']) && (float) $full['total_to_return_to_entity'] <= 0);

        return [
            'setting_id' => (int) $setting->id,
            'entity_name' => $full['entity_name'],
            'lottery_name' => $full['lottery_name'],
            'draw_date_label' => $full['draw_date_label'],
            'expiry_date_label' => $full['expiry_date_label'],
            'is_expired_for_settlement' => $full['is_expired_for_settlement'],
            'is_presencial_mode' => $setting->isModePresencial(),
            'is_archived' => $isArchived,
            'counter_paid_count' => $counterPaidCount,
            'counter_paid_amount' => $counterPaidAmount,
            'mode_label' => $full['mode_label'],
            'lifecycle_code' => $lifecycle['code'],
            'lifecycle_label' => $lifecycle['label'],
            'lifecycle_badge' => $lifecycle['badge'],
            'funds_required_amount' => $full['funds_required_amount'],
            'initial_deposited_amount' => $full['initial_deposited_amount'],
            'transfers_count' => $transfersCount,
            'transfers_amount' => $full['transfers_committed_amount'],
            'direct_payments_count' => $directPaymentsCount,
            'direct_payments_amount' => $full['codes_amount'],
            'donations_count' => $donationsCount,
            'donations_amount' => $full['donations_amount'],
            'total_movements_count' => $transfersCount + $directPaymentsCount + $donationsCount,
            'total_paid_out' => $full['total_paid_out'],
            'remaining_unclaimed' => $full['remaining_unclaimed'],
            'total_to_return_to_entity' => $full['total_to_return_to_entity'],
            'settlement_paid_at_label' => $setting->settlement_paid_at?->format('d/m/Y H:i'),
        ];
    }

    /**
     * Resuelve el estado real del ciclo de pagos para la Entidad.
     *
     * @param  array<string, mixed>  $full
     * @return array{code: string, label: string, badge: string}
     */
    public function resolveEntityLifecycleStatus(EntityLotteryPrizeSetting $setting, array $full): array
    {
        $settlementStatus = (string) ($setting->settlement_status ?: 'pending');

        if ($settlementStatus === 'paid') {
            return [
                'code' => 'paid_completed',
                'label' => 'Liquidado · Todo terminado',
                'badge' => 'bg-success',
            ];
        }

        if ($settlementStatus === 'emitted') {
            return [
                'code' => 'settlement_emitted',
                'label' => 'Liquidación en curso',
                'badge' => 'bg-primary',
            ];
        }

        if ($setting->is_unilaterally_blocked) {
            return [
                'code' => 'blocked',
                'label' => 'Pagos bloqueados',
                'badge' => 'bg-danger',
            ];
        }

        if ($setting->funds_status === EntityLotteryPrizeSetting::FUNDS_PENDING && (float) ($setting->funds_required_amount ?? 0) > 0) {
            return [
                'code' => 'pending_deposit',
                'label' => 'Pendiente de pago a PARTILOT',
                'badge' => 'bg-warning text-dark',
            ];
        }

        if (! $setting->online_payments_enabled && ! $setting->presencial_payments_enabled) {
            return [
                'code' => 'pending_activation',
                'label' => 'Pendiente de activación',
                'badge' => 'bg-secondary',
            ];
        }

        if (! empty($full['is_expired_for_settlement'])) {
            return [
                'code' => 'expired_pending_settlement',
                'label' => 'Plazo finalizado · Pendiente liquidación',
                'badge' => 'bg-warning text-dark',
            ];
        }

        return [
            'code' => 'in_collection',
            'label' => 'En plazo de cobro',
            'badge' => 'bg-info text-dark',
        ];
    }

    /**
     * Listado de conciliaciones para SuperAdmin.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function listAllForSuperAdmin(?int $entityId = null, ?int $lotteryId = null): Collection
    {
        return EntityLotteryPrizeSetting::query()
            ->with(['entity.administration', 'lottery'])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($lotteryId, fn ($q) => $q->where('lottery_id', $lotteryId))
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (EntityLotteryPrizeSetting $s) => $this->buildForSetting($s, false));
    }

    /**
     * Listado de resúmenes agregados para las entidades accesibles del gestor.
     *
     * @param  array<int>  $entityIds
     * @return Collection<int, array<string, mixed>>
     */
    public function listForEntityIds(array $entityIds): Collection
    {
        if ($entityIds === []) {
            return collect();
        }

        return EntityLotteryPrizeSetting::query()
            ->with(['entity', 'lottery'])
            ->whereIn('entity_id', $entityIds)
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (EntityLotteryPrizeSetting $s) => $this->buildEntitySummaryForSetting($s));
    }

    private function shortUserAgent(?string $ua): string
    {
        $ua = trim((string) ($ua ?? ''));
        if ($ua === '') {
            return '—';
        }

        if (str_contains($ua, 'Android')) {
            return 'App / Android';
        }
        if (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') || str_contains($ua, 'iOS')) {
            return 'App / iOS';
        }
        if (str_contains($ua, 'Chrome')) {
            return 'Web / Chrome';
        }
        if (str_contains($ua, 'Safari')) {
            return 'Web / Safari';
        }
        if (str_contains($ua, 'Firefox')) {
            return 'Web / Firefox';
        }

        return mb_strimwidth($ua, 0, 32, '…');
    }
}
