<?php

namespace App\Services;

use App\Models\AdministrationLotteryScrutiny;
use App\Models\Entity;
use App\Models\EntityLotteryPrizeActivationLog;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\Participation;
use App\Models\ParticipationCollection;
use App\Models\ParticipationCollectionItem;
use App\Models\PartilotBillingSetting;
use App\Models\ScrutinyDetailedResult;
use App\Models\User;

class EntityLotteryPrizePaymentService
{
    /**
     * Entidades con reserva confirmada que aún no han cerrado devolución entidad→administración.
     *
     * @return \Illuminate\Support\Collection<int, Entity>
     */
    public function entitiesPendingAdminDevolutionClosure(int $administrationId, int $lotteryId): \Illuminate\Support\Collection
    {
        return Entity::query()
            ->where('administration_id', $administrationId)
            ->whereHas('reserves', fn ($q) => $q->where('lottery_id', $lotteryId)->where('status', 1))
            ->whereDoesntHave('lotteryPrizeSettings', fn ($q) => $q
                ->where('lottery_id', $lotteryId)
                ->whereNotNull('mode_locked_at'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function administrationCanRunScrutiny(int $administrationId, int $lotteryId): bool
    {
        return $this->entitiesPendingAdminDevolutionClosure($administrationId, $lotteryId)->isEmpty();
    }

    public function administrationScrutinyBlockedMessage(int $administrationId, int $lotteryId): ?string
    {
        $pending = $this->entitiesPendingAdminDevolutionClosure($administrationId, $lotteryId);
        if ($pending->isEmpty()) {
            return null;
        }

        $names = $pending->pluck('name')->filter()->implode(', ');

        return 'No se puede escrutinar hasta que todas las entidades hayan confirmado la devolución a la administración'
            .' (liquidación con modalidad de pago de premios).'
            .($names !== '' ? ' Pendientes: '.$names.'.' : '');
    }

    /**
     * Bloquea la modalidad de pago al cerrar devolución entidad→administración.
     */
    public function lockModeFromDevolution(
        int $entityId,
        int $lotteryId,
        string $mode,
        int $userId,
        ?string $onlinePayer = null,
        ?array $presencialContact = null
    ): EntityLotteryPrizeSetting {
        if (! in_array($mode, [EntityLotteryPrizeSetting::MODE_PRESENCIAL, EntityLotteryPrizeSetting::MODE_ONLINE], true)) {
            throw new \InvalidArgumentException('Modalidad de pago de premios no válida.');
        }

        $resolvedPayer = $mode === EntityLotteryPrizeSetting::MODE_ONLINE
            ? ($onlinePayer ?? EntityLotteryPrizeSetting::PAYER_PARTILOT)
            : null;

        if ($resolvedPayer !== null && ! in_array($resolvedPayer, [EntityLotteryPrizeSetting::PAYER_PARTILOT, EntityLotteryPrizeSetting::PAYER_ENTITY], true)) {
            throw new \InvalidArgumentException('Pagador online no válido.');
        }

        $entity = Entity::query()->findOrFail($entityId);
        $hasSoldDigital = $this->entityHasSoldDigitalParticipations($entityId, $lotteryId);

        $fundsStatus = EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
        $contractStatus = EntityLotteryPrizeSetting::CONTRACT_NOT_REQUIRED;
        $onlineEnabled = false;
        $presencialEnabled = false;

        if ($mode === EntityLotteryPrizeSetting::MODE_ONLINE && $resolvedPayer === EntityLotteryPrizeSetting::PAYER_ENTITY) {
            // Legacy: la entidad paga online desde su panel; sin bloqueo PARTILOT.
        } elseif ($mode === EntityLotteryPrizeSetting::MODE_ONLINE) {
            $fundsStatus = EntityLotteryPrizeSetting::FUNDS_PENDING;
            $contractStatus = EntityLotteryPrizeSetting::CONTRACT_PENDING;
        } elseif ($hasSoldDigital) {
            $fundsStatus = EntityLotteryPrizeSetting::FUNDS_PENDING;
            $contractStatus = EntityLotteryPrizeSetting::CONTRACT_PENDING;
        }

        $defaults = $this->defaultContactFromEntity($entity);
        if ($mode === EntityLotteryPrizeSetting::MODE_PRESENCIAL && is_array($presencialContact)) {
            $startDate = trim((string) ($presencialContact['start_date'] ?? ''));
            $schedule = trim((string) ($presencialContact['schedule'] ?? ''));
            $mapsUrl = trim((string) ($presencialContact['maps_url'] ?? ''));
            $notes = trim((string) ($presencialContact['notes'] ?? ''));

            $scheduleParts = [];
            if ($startDate !== '') {
                $formattedStart = $startDate;
                try {
                    $formattedStart = \Carbon\Carbon::parse($startDate)->format('d/m/Y');
                } catch (\Throwable) {
                }
                $scheduleParts[] = 'Inicio de pagos: a partir del '.$formattedStart;
            }
            if ($schedule !== '') {
                $scheduleParts[] = $schedule;
            }

            $notesParts = [];
            if ($notes !== '') {
                $notesParts[] = $notes;
            }
            if ($mapsUrl !== '') {
                $notesParts[] = 'Ubicación Google Maps: '.$mapsUrl;
            }

            $defaults = array_merge($defaults, [
                'presencial_contact_address' => trim((string) ($presencialContact['address'] ?? '')) ?: $defaults['presencial_contact_address'],
                'presencial_contact_city' => trim((string) ($presencialContact['city'] ?? '')) ?: $defaults['presencial_contact_city'],
                'presencial_contact_province' => trim((string) ($presencialContact['province'] ?? '')) ?: $defaults['presencial_contact_province'],
                'presencial_contact_schedule' => $scheduleParts !== [] ? implode(' | ', $scheduleParts) : null,
                'presencial_contact_phone' => trim((string) ($presencialContact['phone'] ?? '')) ?: null,
                'presencial_contact_email' => trim((string) ($presencialContact['email'] ?? '')) ?: null,
                'presencial_contact_notes' => $notesParts !== [] ? implode("\n", $notesParts) : null,
            ]);
        }

        $setting = EntityLotteryPrizeSetting::query()->updateOrCreate(
            [
                'entity_id' => $entityId,
                'lottery_id' => $lotteryId,
            ],
            array_merge($defaults, [
                'prize_payment_mode' => $mode,
                'online_payer' => $resolvedPayer,
                'mode_locked_at' => now(),
                'mode_locked_by_user_id' => $userId,
                'has_sold_digital_participations' => $hasSoldDigital,
                'funds_status' => $fundsStatus,
                'contract_status' => $contractStatus,
                'online_payments_enabled' => $onlineEnabled,
                'presencial_payments_enabled' => $presencialEnabled,
                'blocked_user_message' => EntityLotteryPrizeSetting::DEFAULT_BLOCKED_MESSAGE,
                'unlocked_user_message' => EntityLotteryPrizeSetting::DEFAULT_UNLOCKED_MESSAGE,
            ])
        );

        $this->log($setting, 'mode_selected', [
            'mode' => $mode,
            'online_payer' => $resolvedPayer,
            'has_sold_digital_participations' => $hasSoldDigital,
        ], $userId);

        $this->syncSettingIfSavedScrutinyExists($setting);

        return $setting->fresh();
    }

    /**
     * Tras publicar el escrutinio: recalcula deuda y flags de habilitación.
     */
    public function syncAfterScrutinySaved(AdministrationLotteryScrutiny $scrutiny): void
    {
        $settings = EntityLotteryPrizeSetting::query()
            ->where('lottery_id', $scrutiny->lottery_id)
            ->whereHas('entity', fn ($q) => $q->where('administration_id', $scrutiny->administration_id))
            ->get();

        foreach ($settings as $setting) {
            $this->syncSettingAfterScrutiny($setting, $scrutiny);
        }

        app(ScrutinyPrizeNotificationService::class)->sendAfterScrutinySaved($scrutiny);

        \App\Jobs\NotifyWalletStorageAfterScrutinyJob::dispatch($scrutiny->id);
    }

    public function getSettings(int $entityId, int $lotteryId): ?EntityLotteryPrizeSetting
    {
        return EntityLotteryPrizeSetting::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->first();
    }

    public function refreshFundsFromSavedScrutiny(EntityLotteryPrizeSetting $setting): EntityLotteryPrizeSetting
    {
        $this->syncSettingIfSavedScrutinyExists($setting);

        return $setting->fresh();
    }

    /**
     * Máximo premio_por_decimo del escrutinio guardado para el set de la participación.
     */
    public function maxPremioPorDecimo(Participation $participation): float
    {
        $participation->loadMissing('set');
        $setId = (int) ($participation->set_id ?? $participation->set?->id ?? 0);
        $entityId = (int) ($participation->entity_id ?? $participation->set?->entity_id ?? 0);
        $lotteryId = $this->resolveLotteryId($participation);

        if ($setId <= 0 || $entityId <= 0 || ! $lotteryId) {
            return 0.0;
        }

        $max = ScrutinyDetailedResult::query()
            ->join(
                'administration_lottery_scrutinies',
                'scrutiny_detailed_results.scrutiny_id',
                '=',
                'administration_lottery_scrutinies.id'
            )
            ->where('scrutiny_detailed_results.set_id', $setId)
            ->where('scrutiny_detailed_results.entity_id', $entityId)
            ->where('administration_lottery_scrutinies.lottery_id', $lotteryId)
            ->where('administration_lottery_scrutinies.is_scrutinized', true)
            ->max('scrutiny_detailed_results.premio_por_decimo');

        return (float) ($max ?? 0);
    }

    /**
     * True si algún décimo asociado supera el umbral de cobro online.
     */
    public function exceedsOnlineDecimoThreshold(Participation $participation): bool
    {
        $threshold = (float) config('prize_wallet.max_online_prize_per_decimo', 2000);

        return $this->maxPremioPorDecimo($participation) > $threshold;
    }

    /**
     * @return array{cobrable: bool, payment_blocked: bool, block_reason: ?string, user_message: ?string}
     */
    public function evaluateOnlineCollection(Participation $participation, ?float $prizeAmount = null): array
    {
        $lotteryId = $this->resolveLotteryId($participation);
        $entityId = (int) ($participation->entity_id ?? $participation->set?->entity_id ?? 0);

        if (! $lotteryId || ! $entityId) {
            return $this->blocked('missing_context', null, $prizeAmount);
        }

        if ($this->isCollectedOrReservedOnline($participation)) {
            return $this->blocked('already_collected', EntityLotteryPrizeSetting::LOPD_ALREADY_MANAGED_MESSAGE, $prizeAmount);
        }

        if ($this->exceedsOnlineDecimoThreshold($participation)) {
            return $this->blocked(
                'high_decimo_prize',
                EntityLotteryPrizeSetting::HIGH_DECIMO_PRIZE_MESSAGE,
                $prizeAmount
            );
        }

        $setting = $this->getSettings($entityId, $lotteryId);
        if (! $setting) {
            return $this->blocked('no_settings', null, $prizeAmount);
        }

        if ($setting->is_unilaterally_blocked) {
            $blockMsg = $setting->unilateral_block_user_message ?: EntityLotteryPrizeSetting::DEFAULT_UNILATERAL_BLOCK_MESSAGE;

            return $this->blocked('unilateral_block', $blockMsg, $prizeAmount);
        }

        if (! $setting->isModeOnline()) {
            if ($this->canCollectDigitalUnderPresencialMode($participation, $setting)) {
                return $this->evaluateDigitalOnlineUnderPresencialMode($setting, $prizeAmount);
            }

            return $this->blocked('mode_presencial', $this->presencialContactMessage($setting), $prizeAmount);
        }

        if ($setting->isOnlinePayerEntity()) {
            if (! $setting->online_payments_enabled) {
                return $this->blocked('awaiting_scrutiny', $setting->blocked_user_message, $prizeAmount);
            }

            return [
                'cobrable' => true,
                'payment_blocked' => false,
                'block_reason' => null,
                'user_message' => $this->formatUserMessage($setting->unlocked_user_message, $prizeAmount),
            ];
        }

        if (! $setting->online_payments_enabled) {
            return $this->blocked('not_activated', $setting->blocked_user_message, $prizeAmount);
        }

        if (! $setting->fundsAreConfirmed()) {
            return $this->blocked('funds_pending', $setting->blocked_user_message, $prizeAmount);
        }

        if (! $setting->contractIsSatisfied()) {
            return $this->blocked('contract_pending', $setting->blocked_user_message, $prizeAmount);
        }

        return [
            'cobrable' => true,
            'payment_blocked' => false,
            'block_reason' => null,
            'user_message' => $this->formatUserMessage($setting->unlocked_user_message, $prizeAmount),
        ];
    }

    /**
     * @return array{allowed: bool, reason: ?string, message: ?string}
     */
    public function evaluatePresencialPayment(Participation $participation, ?float $prizeAmount = null): array
    {
        if ($participation->requiresOnlinePrizeCollection()) {
            return ['allowed' => false, 'reason' => 'online_only', 'message' => 'Esta participación solo se cobra online (digital o digitalizada).'];
        }

        $lotteryId = $this->resolveLotteryId($participation);
        $entityId = (int) ($participation->entity_id ?? $participation->set?->entity_id ?? 0);

        if (! $lotteryId || ! $entityId) {
            return ['allowed' => false, 'reason' => 'missing_context', 'message' => 'No se puede validar el pago presencial.'];
        }

        if ($this->isCollectedOrReservedOnline($participation)) {
            return [
                'allowed' => false,
                'reason' => 'collected_online',
                'message' => EntityLotteryPrizeSetting::LOPD_ALREADY_MANAGED_MESSAGE,
            ];
        }

        if ($participation->status === 'pagada' || $participation->collected_at) {
            return ['allowed' => false, 'reason' => 'already_paid', 'message' => 'Esta participación ya está pagada.'];
        }

        $setting = $this->getSettings($entityId, $lotteryId);
        if (! $setting) {
            return ['allowed' => false, 'reason' => 'no_settings', 'message' => 'El cobro de premios aún no está configurado para esta entidad.'];
        }

        if ($setting->is_unilaterally_blocked) {
            return [
                'allowed' => false,
                'reason' => 'unilateral_block',
                'message' => $this->formatUserMessage(
                    $setting->unilateral_block_user_message ?: EntityLotteryPrizeSetting::DEFAULT_UNILATERAL_BLOCK_MESSAGE,
                    $prizeAmount
                ),
            ];
        }

        $highDecimoPrize = $this->exceedsOnlineDecimoThreshold($participation);

        // Premios grandes (> umbral por décimo): el gestor puede registrar cobro presencial
        // aunque la entidad tenga modalidad online y el presencial no esté “activado”.
        if ($highDecimoPrize) {
            return ['allowed' => true, 'reason' => 'high_decimo_prize', 'message' => null];
        }

        if (! $setting->isModePresencial()) {
            return ['allowed' => false, 'reason' => 'mode_online', 'message' => 'Esta entidad gestiona el cobro de premios online a través de PARTILOT.'];
        }

        if ($setting->has_sold_digital_participations) {
            if (! $setting->fundsAreConfirmed() || ! $setting->contractIsSatisfied()) {
                return ['allowed' => false, 'reason' => 'digital_block', 'message' => 'El pago presencial está bloqueado hasta completar el ingreso de participaciones digitales y la firma del contrato.'];
            }
        }

        if (! $setting->presencial_payments_enabled) {
            return ['allowed' => false, 'reason' => 'not_activated', 'message' => 'El pago presencial aún no está habilitado para esta entidad.'];
        }

        return ['allowed' => true, 'reason' => null, 'message' => null];
    }

    /**
     * @param  array<int>  $participationIds
     */
    public function canGroupMultientityTransfer(array $participationIds): array
    {
        $participations = Participation::query()
            ->whereIn('id', $participationIds)
            ->with('set.reserve')
            ->get();

        if ($participations->isEmpty()) {
            return ['allowed' => false, 'message' => 'Ninguna participación válida.'];
        }

        $entityIds = $participations->map(fn (Participation $p) => (int) ($p->entity_id ?? $p->set?->entity_id ?? 0))
            ->filter()
            ->unique()
            ->values();

        if ($entityIds->count() < 2) {
            return ['allowed' => true, 'message' => null];
        }

        foreach ($participations as $participation) {
            $evaluation = $this->evaluateOnlineCollection($participation);
            if (! $evaluation['cobrable']) {
                return [
                    'allowed' => false,
                    'message' => 'No puedes agrupar participaciones de varias entidades hasta que todas estén habilitadas para cobro online.',
                ];
            }
        }

        return ['allowed' => true, 'message' => null];
    }

    /**
     * SEC-029: decremento atómico de la bolsa de solvencia al confirmar un cobro online verificado.
     */
    public function reserveDepositedFundsForVerifiedCollection(ParticipationCollection $collection): void
    {
        foreach ($this->partilotPaidAmountsBySetting($collection) as $key => $amount) {
            [$entityId, $lotteryId] = array_map('intval', explode(':', $key, 2));

            $setting = EntityLotteryPrizeSetting::query()
                ->where('entity_id', $entityId)
                ->where('lottery_id', $lotteryId)
                ->lockForUpdate()
                ->first();

            if (! $setting || $setting->isOnlinePayerEntity()) {
                continue;
            }

            $newDeposited = round((float) $setting->funds_deposited_amount - $amount, 2);
            if ($newDeposited < 0) {
                throw new \RuntimeException('Fondos de solvencia insuficientes para confirmar el cobro.');
            }

            $setting->update(['funds_deposited_amount' => $newDeposited]);
        }
    }

    /**
     * Devuelve a la bolsa de solvencia lo descontado al verificar un cobro que luego se revierte (error bancario).
     */
    public function releaseDepositedFundsForRevertedCollection(ParticipationCollection $collection): void
    {
        foreach ($this->partilotPaidAmountsBySetting($collection) as $key => $amount) {
            [$entityId, $lotteryId] = array_map('intval', explode(':', $key, 2));

            $setting = EntityLotteryPrizeSetting::query()
                ->where('entity_id', $entityId)
                ->where('lottery_id', $lotteryId)
                ->lockForUpdate()
                ->first();

            if (! $setting || $setting->isOnlinePayerEntity()) {
                continue;
            }

            $setting->update([
                'funds_deposited_amount' => round((float) $setting->funds_deposited_amount + $amount, 2),
            ]);
        }
    }

    /**
     * Importe ya pagado por PARTILOT en cobros verificados (descontado de la bolsa de solvencia).
     */
    public function consumedVerifiedCollectionAmount(int $entityId, int $lotteryId): float
    {
        return round((float) ParticipationCollectionItem::query()
            ->where('participation_collection_items.entity_id', $entityId)
            ->whereHas('collection', fn ($q) => $q->whereIn('status', ParticipationCollection::COLLECTED_STATUSES))
            ->whereHas('participation.set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->sum('amount'), 2);
    }

    /**
     * @return array<string, float> clave "entityId:lotteryId" => importe
     */
    protected function partilotPaidAmountsBySetting(ParticipationCollection $collection): array
    {
        $collection->load(['items.participation.set.reserve']);

        $amountsBySettingKey = [];

        foreach ($collection->items as $item) {
            $participation = $item->participation;
            if (! $participation) {
                continue;
            }

            $entityId = (int) ($item->entity_id ?? $participation->entity_id ?? $participation->set?->entity_id ?? 0);
            $lotteryId = $this->resolveLotteryId($participation);
            if (! $entityId || ! $lotteryId) {
                continue;
            }

            $setting = $this->getSettings($entityId, $lotteryId);
            if (! $setting || $setting->isOnlinePayerEntity()) {
                continue;
            }

            $amount = round((float) ($item->amount ?? 0), 2);
            if ($amount <= 0) {
                continue;
            }

            $key = $entityId.':'.$lotteryId;
            $amountsBySettingKey[$key] = ($amountsBySettingKey[$key] ?? 0.0) + $amount;
        }

        return array_map(fn ($amount) => round($amount, 2), $amountsBySettingKey);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, EntityLotteryPrizeSetting>
     */
    public function listForSuperAdmin(?string $fundsStatus = null, ?string $mode = null)
    {
        $settings = EntityLotteryPrizeSetting::query()
            ->with(['entity.administration', 'lottery'])
            ->whereNotNull('prize_payment_mode')
            ->when($fundsStatus, fn ($q) => $q->where('funds_status', $fundsStatus))
            ->when($mode, fn ($q) => $q->where('prize_payment_mode', $mode))
            ->orderByDesc('updated_at')
            ->get();

        foreach ($settings as $setting) {
            $this->syncSettingIfSavedScrutinyExists($setting);
        }

        if ($settings->isEmpty()) {
            return $settings;
        }

        return EntityLotteryPrizeSetting::query()
            ->with(['entity.administration', 'lottery'])
            ->whereIn('id', $settings->pluck('id'))
            ->orderByDesc('updated_at')
            ->get();
    }

    public function confirmFunds(
        EntityLotteryPrizeSetting $setting,
        int $userId,
        ?float $depositedAmount = null
    ): EntityLotteryPrizeSetting {
        if ($setting->funds_status === EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED) {
            throw new \InvalidArgumentException('Esta entidad no requiere confirmación de fondos.');
        }

        $amount = $depositedAmount ?? (float) $setting->funds_required_amount;

        $setting->update([
            'funds_deposited_amount' => $amount,
            'funds_status' => EntityLotteryPrizeSetting::FUNDS_CONFIRMED,
            'funds_confirmed_at' => now(),
            'funds_confirmed_by_user_id' => $userId,
        ]);

        $this->log($setting, 'funds_confirmed', [
            'funds_deposited_amount' => $amount,
        ], $userId);

        return $setting->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function presencialContactPayload(EntityLotteryPrizeSetting $setting): array
    {
        return [
            'text' => $setting->presencial_contact_text,
            'address' => $setting->presencial_contact_address,
            'city' => $setting->presencial_contact_city,
            'province' => $setting->presencial_contact_province,
            'schedule' => $setting->presencial_contact_schedule,
            'phone' => $setting->presencial_contact_phone,
            'email' => $setting->presencial_contact_email,
            'notes' => $setting->presencial_contact_notes,
            'formatted' => $this->presencialContactMessage($setting),
        ];
    }

    /**
     * @param  array<string, string|null>  $data
     */
    public function updatePresencialContact(
        EntityLotteryPrizeSetting $setting,
        array $data,
        int $userId
    ): EntityLotteryPrizeSetting {
        if (! $setting->isModePresencial()) {
            throw new \InvalidArgumentException('El contacto presencial solo aplica a modalidad presencial.');
        }

        $setting->update(array_filter([
            'presencial_contact_text' => $data['presencial_contact_text'] ?? null,
            'presencial_contact_address' => $data['presencial_contact_address'] ?? null,
            'presencial_contact_city' => $data['presencial_contact_city'] ?? null,
            'presencial_contact_province' => $data['presencial_contact_province'] ?? null,
            'presencial_contact_schedule' => $data['presencial_contact_schedule'] ?? null,
            'presencial_contact_phone' => $data['presencial_contact_phone'] ?? null,
            'presencial_contact_email' => $data['presencial_contact_email'] ?? null,
            'presencial_contact_notes' => $data['presencial_contact_notes'] ?? null,
        ], fn ($v) => $v !== null));

        $this->log($setting, 'presencial_contact_updated', $data, $userId);

        return $setting->fresh();
    }

    public function entityCanFundOnlinePayout(int $entityId, int $lotteryId): bool
    {
        $setting = $this->getSettings($entityId, $lotteryId);
        if (! $setting) {
            return false;
        }

        if ($setting->isModeOnline()) {
            if ($setting->isOnlinePayerEntity()) {
                return $setting->online_payments_enabled;
            }

            return $setting->online_payments_enabled
                && $setting->fundsAreConfirmed()
                && $setting->contractIsSatisfied();
        }

        if ($setting->isModePresencial() && $setting->has_sold_digital_participations) {
            return $setting->online_payments_enabled
                && $setting->fundsAreConfirmed()
                && $setting->contractIsSatisfied();
        }

        return false;
    }

    /**
     * @return array{allowed: bool, message: ?string}
     */
    public function validateCollectionForSepaExport(ParticipationCollection $collection): array
    {
        $collection->loadMissing(['items.participation.set.reserve', 'items.participation.entity']);

        $checked = [];
        foreach ($collection->items as $item) {
            $participation = $item->participation;
            if (! $participation) {
                continue;
            }

            $entityId = (int) ($item->entity_id ?? $participation->entity_id ?? $participation->set?->entity_id ?? 0);
            $lotteryId = (int) ($participation->set?->reserve?->lottery_id ?? 0);
            if (! $entityId || ! $lotteryId) {
                return [
                    'allowed' => false,
                    'message' => 'No se puede verificar la solvencia de una participación del lote.',
                ];
            }

            $key = $entityId.':'.$lotteryId;
            if (isset($checked[$key])) {
                continue;
            }

            if (! $this->entityCanFundOnlinePayout($entityId, $lotteryId)) {
                $entityName = $participation->entity?->name ?? 'Entidad';
                $setting = $this->getSettings($entityId, $lotteryId);
                $message = $setting && $setting->isOnlinePayerEntity()
                    ? "«{$entityName}» aún no tiene habilitado el cobro online para este sorteo."
                    : "«{$entityName}» no tiene fondos confirmados y cobro online activo para este sorteo.";

                return [
                    'allowed' => false,
                    'message' => $message,
                ];
            }

            $checked[$key] = true;
        }

        return ['allowed' => true, 'message' => null];
    }

    /**
     * Cuenta ordenante del XML de premios según quién paga: PARTILOT (online PARTILOT o digitales en presencial)
     * o la administración (online gestionado por la entidad).
     *
     * @param  iterable<ParticipationCollection>  $collections
     * @return array{ok: bool, message: ?string, payer: ?string, name: ?string, nif: ?string, address: ?string, iban: ?string}
     */
    public function resolveSepaDebtor(iterable $collections, Entity $entity): array
    {
        $payers = [];
        foreach ($collections as $collection) {
            $collection->loadMissing(['items.participation.set.reserve']);
            foreach ($collection->items as $item) {
                $participation = $item->participation;
                $entityId = (int) ($item->entity_id ?? $participation?->entity_id ?? $participation?->set?->entity_id ?? 0);
                $lotteryId = (int) ($participation?->set?->reserve?->lottery_id ?? 0);
                if (! $entityId || ! $lotteryId) {
                    continue;
                }
                $setting = $this->getSettings($entityId, $lotteryId);
                $payers[$setting && $setting->isOnlinePayerEntity() ? 'administration' : EntityLotteryPrizeSetting::PAYER_PARTILOT] = true;
            }
        }

        if (count($payers) > 1) {
            return $this->sepaDebtorError('Las solicitudes mezclan sorteos que paga PARTILOT con sorteos que paga la administración. Genera una orden por cada pagador.');
        }

        $payer = array_key_first($payers) ?? EntityLotteryPrizeSetting::PAYER_PARTILOT;

        if ($payer === 'administration') {
            $administration = $entity->administration;
            $iban = $administration && $administration->account
                ? strtoupper(preg_replace('/\s+/', '', (string) $administration->account))
                : '';
            if ($iban !== '' && ! str_starts_with($iban, 'ES')) {
                $iban = 'ES'.$iban;
            }
            if ($iban === '') {
                return $this->sepaDebtorError('La administración no tiene cuenta bancaria configurada.');
            }

            return [
                'ok' => true,
                'message' => null,
                'payer' => $payer,
                'name' => $administration->name ?: $administration->society,
                'nif' => $administration->nif_cif,
                'address' => $administration->address,
                'iban' => $iban,
            ];
        }

        $settings = PartilotBillingSetting::current();
        $iban = $settings->creditorIban();
        if ($iban === '') {
            return $this->sepaDebtorError('PARTILOT no tiene cuenta bancaria configurada (Ajustes → Config. factura auto).');
        }

        return [
            'ok' => true,
            'message' => null,
            'payer' => $payer,
            'name' => $settings->company_name ?: 'PARTILOT',
            'nif' => $settings->paymentDebtorDocument() ?: $settings->nif_cif,
            'address' => $settings->address,
            'iban' => $iban,
        ];
    }

    /**
     * @return array{ok: bool, message: ?string, payer: ?string, name: ?string, nif: ?string, address: ?string, iban: ?string}
     */
    private function sepaDebtorError(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'payer' => null, 'name' => null, 'nif' => null, 'address' => null, 'iban' => null];
    }

    protected function canCollectDigitalUnderPresencialMode(
        Participation $participation,
        EntityLotteryPrizeSetting $setting
    ): bool {
        return $setting->isModePresencial()
            && $setting->has_sold_digital_participations
            && $participation->requiresOnlinePrizeCollection();
    }

    /**
     * @return array{cobrable: bool, payment_blocked: bool, block_reason: ?string, user_message: ?string}
     */
    protected function evaluateDigitalOnlineUnderPresencialMode(
        EntityLotteryPrizeSetting $setting,
        ?float $prizeAmount
    ): array {
        if (! $setting->fundsAreConfirmed()) {
            return $this->blocked('funds_pending', $setting->blocked_user_message, $prizeAmount);
        }

        if (! $setting->contractIsSatisfied()) {
            return $this->blocked('contract_pending', $setting->blocked_user_message, $prizeAmount);
        }

        if (! $setting->online_payments_enabled) {
            return $this->blocked('not_activated', $setting->blocked_user_message, $prizeAmount);
        }

        return [
            'cobrable' => true,
            'payment_blocked' => false,
            'block_reason' => null,
            'user_message' => $this->formatUserMessage($setting->unlocked_user_message, $prizeAmount),
        ];
    }

    public function markContractSigned(EntityLotteryPrizeSetting $setting, int $userId): EntityLotteryPrizeSetting
    {
        if ($setting->contract_status === EntityLotteryPrizeSetting::CONTRACT_NOT_REQUIRED) {
            throw new \InvalidArgumentException('No se requiere contrato para esta configuración.');
        }

        $setting->update([
            'contract_status' => EntityLotteryPrizeSetting::CONTRACT_SIGNED,
            'contract_signed_at' => now(),
            'contract_token' => null,
        ]);

        $this->log($setting, 'contract_signed', ['via' => 'superadmin_manual'], $userId);

        return $setting->fresh();
    }

    public function activateOnlinePayments(
        EntityLotteryPrizeSetting $setting,
        int $userId,
        ?string $unlockedMessage = null
    ): EntityLotteryPrizeSetting {
        if (! $setting->isModeOnline()) {
            throw new \InvalidArgumentException('La modalidad configurada no es pago online.');
        }

        if ($setting->isOnlinePayerEntity()) {
            throw new \InvalidArgumentException('El cobro online lo gestiona la entidad; no requiere activación PARTILOT.');
        }

        if ($setting->funds_status === EntityLotteryPrizeSetting::FUNDS_PENDING) {
            throw new \InvalidArgumentException('Debes confirmar el ingreso de fondos antes de activar el cobro online.');
        }

        if (! $setting->contractIsSatisfied()) {
            throw new \InvalidArgumentException('Debes registrar la firma del contrato antes de activar el cobro online.');
        }

        $setting->update([
            'online_payments_enabled' => true,
            'unlocked_user_message' => $unlockedMessage ?: $setting->unlocked_user_message ?: EntityLotteryPrizeSetting::DEFAULT_UNLOCKED_MESSAGE,
        ]);

        $this->log($setting, 'online_activated', [
            'unlocked_user_message' => $setting->unlocked_user_message,
        ], $userId);

        $this->notifyUsersPrizePaymentsUnlocked($setting, 'online');

        return $setting->fresh();
    }

    public function activatePresencialPayments(EntityLotteryPrizeSetting $setting, int $userId): EntityLotteryPrizeSetting
    {
        if (! $setting->isModePresencial()) {
            throw new \InvalidArgumentException('La modalidad configurada no es pago presencial.');
        }

        if ($setting->has_sold_digital_participations) {
            if ($setting->funds_status === EntityLotteryPrizeSetting::FUNDS_PENDING) {
                throw new \InvalidArgumentException('Debes confirmar el ingreso de fondos de participaciones digitales.');
            }
            if (! $setting->contractIsSatisfied()) {
                throw new \InvalidArgumentException('Debes registrar la firma del contrato antes de activar el pago presencial.');
            }
        }

        $setting->update([
            'presencial_payments_enabled' => true,
        ]);

        if ($setting->has_sold_digital_participations) {
            $setting->update(['online_payments_enabled' => true]);
            $this->notifyUsersPrizePaymentsUnlocked($setting->fresh(), 'online');
        }

        $this->log($setting, 'presencial_activated', [], $userId);

        return $setting->fresh();
    }

    public function updateAdminMessages(
        EntityLotteryPrizeSetting $setting,
        int $userId,
        ?string $blockedMessage,
        ?string $unlockedMessage,
        ?string $unilateralBlockMessage = null,
        ?array $presencialFields = null
    ): EntityLotteryPrizeSetting {
        $updates = array_filter([
            'blocked_user_message' => $blockedMessage,
            'unlocked_user_message' => $unlockedMessage,
            'unilateral_block_user_message' => $unilateralBlockMessage,
        ], fn ($v) => $v !== null);

        if (is_array($presencialFields)) {
            foreach ([
                'presencial_contact_address',
                'presencial_contact_city',
                'presencial_contact_province',
                'presencial_contact_schedule',
                'presencial_contact_phone',
                'presencial_contact_email',
                'presencial_contact_notes',
            ] as $field) {
                if (array_key_exists($field, $presencialFields)) {
                    $val = trim((string) ($presencialFields[$field] ?? ''));
                    $updates[$field] = $val !== '' ? $val : null;
                }
            }
        }

        if ($updates !== []) {
            $setting->update($updates);
        }

        $this->log($setting, 'messages_updated', $updates, $userId);

        return $setting->fresh();
    }

    /**
     * Desglose línea a línea del cálculo del importe requerido en Partilot desde el escrutinio guardado.
     *
     * @return array{scrutiny_saved_at: ?string, days_pending_since_scrutiny: ?int, total_scrutiny_prize: float, total_partilot_required: float, lines: list<array<string, mixed>>}
     */
    public function buildFundsCalculationBreakdown(EntityLotteryPrizeSetting $setting): array
    {
        $setting->loadMissing(['entity', 'lottery']);
        $adminId = $setting->entity?->administration_id;
        $scrutiny = $adminId
            ? AdministrationLotteryScrutiny::query()
                ->where('lottery_id', $setting->lottery_id)
                ->where('administration_id', $adminId)
                ->where('is_saved', true)
                ->first()
            : null;

        $daysPending = null;
        if ($scrutiny?->saved_at && $setting->funds_status === EntityLotteryPrizeSetting::FUNDS_PENDING) {
            $daysPending = (int) $scrutiny->saved_at->copy()->startOfDay()->diffInDays(now()->startOfDay());
        }

        if (! $scrutiny) {
            return [
                'scrutiny_saved_at' => null,
                'days_pending_since_scrutiny' => null,
                'total_scrutiny_prize' => 0.0,
                'total_partilot_required' => round((float) $setting->funds_required_amount, 2),
                'lines' => [],
            ];
        }

        $rows = ScrutinyDetailedResult::query()
            ->where('scrutiny_id', $scrutiny->id)
            ->where('entity_id', $setting->entity_id)
            ->where('total_participations', '>', 0)
            ->with('set')
            ->get();

        $lines = [];
        $totalScrutiny = 0.0;
        $isPresencial = $setting->isModePresencial();

        foreach ($rows as $row) {
            $set = $row->set;
            $isDigitalOnly = $set && ((int) ($set->digital_participations ?? 0) > 0) && ((int) ($set->physical_participations ?? 0) <= 0);
            $isPhysicalOnly = $set && ((int) ($set->physical_participations ?? 0) > 0) && ((int) ($set->digital_participations ?? 0) <= 0);
            $typeLabel = $isDigitalOnly ? 'Digital' : ($isPhysicalOnly ? 'Físico' : 'Mixto');

            $subtotal = round((float) $row->premio_total, 2);
            $totalScrutiny += $subtotal;
            $includedInPartilot = ! $isPresencial || $isDigitalOnly;

            $lines[] = [
                'set_name' => $set?->set_name ?? ('Set #'.$row->set_id),
                'type_label' => $typeLabel,
                'winning_number' => $row->winning_number,
                'participations' => (int) $row->total_participations,
                'premio_por_participacion' => round((float) $row->premio_por_participacion, 2),
                'subtotal' => $subtotal,
                'included_in_partilot' => $includedInPartilot,
            ];
        }

        return [
            'scrutiny_saved_at' => $scrutiny->saved_at?->format('d/m/Y H:i'),
            'days_pending_since_scrutiny' => $daysPending,
            'total_scrutiny_prize' => round($totalScrutiny, 2),
            'total_partilot_required' => round((float) $setting->funds_required_amount, 2),
            'lines' => $lines,
        ];
    }

    public function sendContractInvitation(EntityLotteryPrizeSetting $setting, int $userId): EntityLotteryPrizeSetting
    {
        if ($setting->contract_status !== EntityLotteryPrizeSetting::CONTRACT_PENDING) {
            throw new \InvalidArgumentException('No se requiere envío de contrato para esta configuración.');
        }

        $setting->loadMissing('entity');
        $entity = $setting->entity;
        $recipientEmail = $entity?->email;
        if (! $recipientEmail) {
            throw new \InvalidArgumentException('La entidad no tiene email configurado para enviar el contrato.');
        }

        $token = \Illuminate\Support\Str::random(64);
        $setting->update([
            'contract_token' => $token,
            'contract_sent_at' => now(),
        ]);

        $this->log($setting, 'contract_sent', ['recipient_email' => $recipientEmail], $userId);

        try {
            \Illuminate\Support\Facades\Mail::to($recipientEmail)->send(
                new \App\Mail\PrizePaymentContractMail($setting->fresh(['entity', 'lottery']), $token)
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando contrato de premios: '.$e->getMessage());
            throw new \RuntimeException('No se pudo enviar el email del contrato.');
        }

        return $setting->fresh();
    }

    public function signContractByToken(
        string $token,
        string $signerName,
        ?int $userId = null,
        ?string $ip = null
    ): EntityLotteryPrizeSetting {
        $setting = EntityLotteryPrizeSetting::query()
            ->where('contract_token', $token)
            ->first();

        if (! $setting || $setting->contract_status !== EntityLotteryPrizeSetting::CONTRACT_PENDING) {
            throw new \InvalidArgumentException('El enlace de firma no es válido o el contrato ya fue gestionado.');
        }

        $setting->update([
            'contract_status' => EntityLotteryPrizeSetting::CONTRACT_SIGNED,
            'contract_signed_at' => now(),
            'contract_token' => null,
            'contract_signed_by_user_id' => $userId,
            'contract_signer_name' => $signerName,
        ]);

        $this->log($setting, 'contract_signed', [
            'signer_name' => $signerName,
            'ip' => $ip,
            'via' => 'token',
        ], $userId);

        return $setting->fresh();
    }

    public function changeModeBySuperAdmin(
        EntityLotteryPrizeSetting $setting,
        string $mode,
        int $userId,
        ?string $onlinePayer = null
    ): EntityLotteryPrizeSetting {
        if (! in_array($mode, [EntityLotteryPrizeSetting::MODE_PRESENCIAL, EntityLotteryPrizeSetting::MODE_ONLINE], true)) {
            throw new \InvalidArgumentException('Modalidad no válida.');
        }

        $resolvedPayer = $mode === EntityLotteryPrizeSetting::MODE_ONLINE
            ? ($onlinePayer ?? EntityLotteryPrizeSetting::PAYER_PARTILOT)
            : null;

        $previous = $setting->prize_payment_mode;
        $hasDigital = $setting->has_sold_digital_participations;

        $fundsStatus = EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
        $contractStatus = EntityLotteryPrizeSetting::CONTRACT_NOT_REQUIRED;

        if ($mode === EntityLotteryPrizeSetting::MODE_ONLINE && $resolvedPayer === EntityLotteryPrizeSetting::PAYER_ENTITY) {
            // Sin requisitos PARTILOT.
        } elseif ($mode === EntityLotteryPrizeSetting::MODE_ONLINE) {
            $fundsStatus = EntityLotteryPrizeSetting::FUNDS_PENDING;
            $contractStatus = EntityLotteryPrizeSetting::CONTRACT_PENDING;
        } elseif ($hasDigital) {
            $fundsStatus = EntityLotteryPrizeSetting::FUNDS_PENDING;
            $contractStatus = EntityLotteryPrizeSetting::CONTRACT_PENDING;
        }

        $setting->update([
            'prize_payment_mode' => $mode,
            'online_payer' => $resolvedPayer,
            'funds_status' => $fundsStatus,
            'contract_status' => $contractStatus,
            'online_payments_enabled' => false,
            'presencial_payments_enabled' => $mode === EntityLotteryPrizeSetting::MODE_PRESENCIAL && ! $hasDigital,
            'contract_token' => null,
            'contract_sent_at' => null,
        ]);

        $this->log($setting, 'mode_changed_by_superadmin', [
            'from' => $previous,
            'to' => $mode,
            'online_payer' => $resolvedPayer,
        ], $userId);

        $this->syncSettingIfSavedScrutinyExists($setting);

        return $setting->fresh();
    }

    public function blockPaymentsBySuperAdmin(
        EntityLotteryPrizeSetting $setting,
        int $userId,
        ?string $customBlockMessage = null
    ): EntityLotteryPrizeSetting {
        $updates = [
            'online_payments_enabled' => false,
            'presencial_payments_enabled' => false,
            'is_unilaterally_blocked' => true,
            'unilaterally_blocked_at' => now(),
            'unilaterally_blocked_by_user_id' => $userId,
        ];
        if ($customBlockMessage !== null && trim($customBlockMessage) !== '') {
            $updates['unilateral_block_user_message'] = trim($customBlockMessage);
        }

        $setting->update($updates);
        $this->log($setting, 'unilateral_block_enabled', [], $userId);

        // Notificar por push + in-app a todos los usuarios premiados de la entidad
        $setting->loadMissing(['entity', 'lottery']);
        $msgTemplate = $setting->unilateral_block_user_message ?: EntityLotteryPrizeSetting::DEFAULT_UNILATERAL_BLOCK_MESSAGE;
        $plainMsg = str_replace(' de {amount}€', '', str_replace('{amount}€', 'tu premio', $msgTemplate));
        $userIds = $this->winningWalletUserIdsForEntityLottery((int) $setting->entity_id, (int) $setting->lottery_id);

        if ($userIds !== []) {
            $inbox = app(AppInboxNotificationService::class);
            foreach ($userIds as $recipientId) {
                try {
                    $inbox->notifyUser(
                        recipientUserId: (int) $recipientId,
                        entityId: (int) $setting->entity_id,
                        administrationId: $setting->entity?->administration_id ? (int) $setting->entity->administration_id : null,
                        senderId: $userId,
                        kind: 'cobro_premios_bloqueado_entidad',
                        title: 'Aviso importante sobre el cobro de tu premio',
                        message: $plainMsg,
                        meta: [
                            'entity_id' => (int) $setting->entity_id,
                            'lottery_id' => (int) $setting->lottery_id,
                        ],
                        sendPush: true,
                    );
                } catch (\Throwable $e) {
                    \Log::warning("Push bloqueo unilateral user #{$recipientId}: ".$e->getMessage());
                }
            }
        }

        return $setting->fresh();
    }

    public function unblockPaymentsBySuperAdmin(EntityLotteryPrizeSetting $setting, int $userId): EntityLotteryPrizeSetting
    {
        $setting->update([
            'is_unilaterally_blocked' => false,
            'unilaterally_blocked_at' => null,
            'unilaterally_blocked_by_user_id' => null,
        ]);

        $this->log($setting, 'unilateral_block_removed', [], $userId);

        return $setting->fresh();
    }

    /**
     * @return list<int>
     */
    public function winningWalletUserIdsForEntityLottery(int $entityId, int $lotteryId): array
    {
        $apiController = app(\App\Http\Controllers\ApiController::class);
        $userIds = [];

        $participations = Participation::query()
            ->where('entity_id', $entityId)
            ->whereNotNull('buyer_name')
            ->whereNull('collected_at')
            ->whereNull('donated_at')
            ->where('status', '!=', 'pagada')
            ->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->with('set.reserve.lottery')
            ->get();

        foreach ($participations as $participation) {
            $buyer = (string) $participation->buyer_name;
            if ($buyer === '' || ! ctype_digit($buyer)) {
                continue;
            }

            $ref = $this->buildReferenceFromParticipation($participation);
            if ($ref === '') {
                continue;
            }

            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            if (! ($prizeInfo['has_won'] ?? false) || (float) ($prizeInfo['prize_amount'] ?? 0) <= 0) {
                continue;
            }

            $userIds[] = (int) $buyer;
        }

        return array_values(array_unique($userIds));
    }

    protected function notifyUsersPrizePaymentsUnlocked(EntityLotteryPrizeSetting $setting, string $channel): void
    {
        $setting->loadMissing(['entity', 'lottery']);
        $entity = $setting->entity;
        $lottery = $setting->lottery;
        if (! $entity || ! $lottery) {
            return;
        }

        $userIds = $this->winningWalletUserIdsForEntityLottery((int) $setting->entity_id, (int) $setting->lottery_id);
        if (empty($userIds)) {
            return;
        }

        $inbox = app(AppInboxNotificationService::class);
        $senderId = $inbox->resolveSenderIdForEntity((int) $setting->entity_id) ?? auth()->id();
        if (! $senderId) {
            return;
        }

        $title = 'Cobro de premio disponible';
        $message = $channel === 'online'
            ? "Ya puedes gestionar el cobro de tus participaciones premiadas de {$entity->name} en el sorteo {$lottery->name}."
            : "El cobro presencial de premios de {$entity->name} está habilitado para el sorteo {$lottery->name}.";

        foreach ($userIds as $userId) {
            $user = User::query()->find($userId);
            if (! $user) {
                continue;
            }

            $inbox->notifyUser(
                recipientUserId: $userId,
                entityId: (int) $setting->entity_id,
                administrationId: (int) $entity->administration_id,
                senderId: (int) $senderId,
                kind: 'premio_cobro_activado',
                title: $title,
                message: $message,
                meta: [
                    'entity_lottery_prize_setting_id' => $setting->id,
                    'lottery_id' => $setting->lottery_id,
                    'channel' => $channel,
                ],
                sendPush: true
            );

            if ($user->email) {
                try {
                    \Illuminate\Support\Facades\Mail::to($user->email)->send(
                        new \App\Mail\PrizePaymentActivatedMail($user, $entity, $lottery, $message)
                    );
                } catch (\Throwable $e) {
                    \Log::warning('Fallo enviando email de activación de cobro de premios: '.$e->getMessage());
                }
            }
        }
    }

    protected function buildReferenceFromParticipation(Participation $participation): string
    {
        $participation->loadMissing('set');
        $set = $participation->set;
        if (! $set) {
            return '';
        }

        return $set->referenceForParticipationNumber((int) $participation->participation_number) ?? '';
    }

    public function entityHasSoldDigitalParticipations(int $entityId, int $lotteryId): bool
    {
        return Participation::query()
            ->where('entity_id', $entityId)
            ->sold()
            ->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->where(function ($query) {
                $query->whereRaw("participation_code LIKE '1D/%'")
                    ->orWhereHas('set', function ($sq) {
                        $sq->where('digital_participations', '>', 0)
                            ->where(function ($pq) {
                                $pq->whereNull('physical_participations')
                                    ->orWhere('physical_participations', '<=', 0);
                            });
                    });
            })
            ->exists();
    }

    protected function syncSettingIfSavedScrutinyExists(EntityLotteryPrizeSetting $setting): void
    {
        $entity = $setting->relationLoaded('entity')
            ? $setting->entity
            : Entity::query()->find($setting->entity_id);

        if (! $entity?->administration_id) {
            return;
        }

        $scrutiny = AdministrationLotteryScrutiny::query()
            ->where('lottery_id', $setting->lottery_id)
            ->where('administration_id', $entity->administration_id)
            ->where('is_saved', true)
            ->first();

        if ($scrutiny) {
            $this->syncSettingAfterScrutiny($setting, $scrutiny);
        }
    }

    protected function syncSettingAfterScrutiny(EntityLotteryPrizeSetting $setting, AdministrationLotteryScrutiny $scrutiny): void
    {
        $wasOnlineEnabled = $setting->online_payments_enabled;

        // Recalcular primero si existen digitales nativas vendidas antes de evaluar fondos requeridos
        $hasSoldOnlineCollectible = $this->entityHasSoldDigitalParticipations(
            (int) $setting->entity_id,
            (int) $setting->lottery_id
        );
        $updates = [];
        if ($hasSoldOnlineCollectible !== (bool) $setting->has_sold_digital_participations) {
            $updates['has_sold_digital_participations'] = $hasSoldOnlineCollectible;
            $setting->has_sold_digital_participations = $hasSoldOnlineCollectible;
        }

        $fundsRequired = $this->calculateFundsRequiredAmount($setting, $scrutiny);
        $updates['funds_required_amount'] = $fundsRequired;

        if ($setting->funds_status === EntityLotteryPrizeSetting::FUNDS_CONFIRMED) {
            $stillOwed = $fundsRequired - $this->consumedVerifiedCollectionAmount(
                (int) $setting->entity_id,
                (int) $setting->lottery_id
            );
            if (round($stillOwed, 2) > (float) $setting->funds_deposited_amount) {
                $updates['funds_status'] = EntityLotteryPrizeSetting::FUNDS_PENDING;
            }
        } else {
            $resolvedFundsStatus = $this->resolveFundsStatusAfterScrutiny($setting, $fundsRequired);
            if ($resolvedFundsStatus !== $setting->funds_status) {
                $updates['funds_status'] = $resolvedFundsStatus;
            }
        }

        if ($setting->isModePresencial()
            && ! $setting->has_sold_digital_participations
            && ! $setting->presencial_payments_enabled) {
            $updates['presencial_payments_enabled'] = true;
            $updates['funds_status'] = EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
        }

        if ($setting->isModeOnline()
            && $setting->isOnlinePayerEntity()
            && ! $setting->online_payments_enabled) {
            $updates['online_payments_enabled'] = true;
            $updates['funds_status'] = EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
        }

        $hasChanges = false;
        foreach ($updates as $field => $value) {
            $current = $setting->{$field};
            if (in_array($field, ['funds_required_amount', 'funds_deposited_amount'], true)) {
                if ((float) $current !== (float) $value) {
                    $hasChanges = true;
                    break;
                }
            } elseif ((bool) $current !== (bool) $value || $current !== $value) {
                $hasChanges = true;
                break;
            }
        }

        if (! $hasChanges) {
            return;
        }

        $setting->update($updates);

        if ($setting->isOnlinePayerEntity()
            && ($updates['online_payments_enabled'] ?? false)
            && ! $wasOnlineEnabled) {
            $this->notifyUsersPrizePaymentsUnlocked($setting->fresh(), 'online');
        }
    }

    protected function resolveFundsStatusAfterScrutiny(
        EntityLotteryPrizeSetting $setting,
        float $fundsRequired
    ): string {
        if ($setting->isModeOnline()) {
            if ($setting->isOnlinePayerEntity()) {
                return EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
            }

            return $fundsRequired > 0
                ? EntityLotteryPrizeSetting::FUNDS_PENDING
                : EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
        }

        if ($setting->isModePresencial()) {
            if ($setting->has_sold_digital_participations) {
                return $fundsRequired > 0
                    ? EntityLotteryPrizeSetting::FUNDS_PENDING
                    : EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
            }

            return EntityLotteryPrizeSetting::FUNDS_NOT_REQUIRED;
        }

        return $setting->funds_status;
    }

    protected function calculateFundsRequiredAmount(
        EntityLotteryPrizeSetting $setting,
        AdministrationLotteryScrutiny $scrutiny
    ): float {
        $query = ScrutinyDetailedResult::query()
            ->where('scrutiny_id', $scrutiny->id)
            ->where('entity_id', $setting->entity_id);

        if ($setting->isModeOnline()) {
            if ($setting->isOnlinePayerEntity()) {
                return 0.0;
            }

            return (float) $query->sum('premio_total');
        }

        if ($setting->isModePresencial() && $setting->has_sold_digital_participations) {
            return $this->sumDigitalPrizeAmountForEntity($setting->entity_id, $setting->lottery_id, $scrutiny);
        }

        return 0.0;
    }

    protected function sumDigitalPrizeAmountForEntity(
        int $entityId,
        int $lotteryId,
        AdministrationLotteryScrutiny $scrutiny
    ): float {
        $participations = Participation::query()
            ->where('entity_id', $entityId)
            ->sold()
            ->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->get()
            ->filter(fn (Participation $participation) => $participation->requiresOnlinePrizeCollection());

        if ($participations->isEmpty()) {
            return 0.0;
        }

        $total = 0.0;

        $nativeDigitalSetIds = $participations
            ->filter(fn (Participation $participation) => str_starts_with((string) $participation->participation_code, '1D/'))
            ->pluck('set_id')
            ->unique()
            ->all();

        if (! empty($nativeDigitalSetIds)) {
            $total += (float) ScrutinyDetailedResult::query()
                ->where('scrutiny_id', $scrutiny->id)
                ->where('entity_id', $entityId)
                ->whereIn('set_id', $nativeDigitalSetIds)
                ->sum('premio_total');
        }

        $digitalizedPhysical = $participations
            ->filter(fn (Participation $participation) => ! str_starts_with((string) $participation->participation_code, '1D/'));

        foreach ($digitalizedPhysical->groupBy('set_id') as $setId => $group) {
            $count = $group->count();
            $results = ScrutinyDetailedResult::query()
                ->where('scrutiny_id', $scrutiny->id)
                ->where('entity_id', $entityId)
                ->where('set_id', $setId)
                ->where('total_participations', '>', 0)
                ->get();

            foreach ($results as $result) {
                $total += $count * (float) $result->premio_por_participacion;
            }
        }

        return $total;
    }

    protected function resolveLotteryId(Participation $participation): ?int
    {
        $participation->loadMissing('set.reserve');

        return $participation->set?->reserve?->lottery_id
            ? (int) $participation->set->reserve->lottery_id
            : null;
    }

    protected function isNativeDigitalParticipation(Participation $participation): bool
    {
        $code = (string) ($participation->participation_code ?? '');
        if (str_starts_with($code, '1D/')) {
            return true;
        }

        $participation->loadMissing('set');

        return ($participation->set?->digital_participations ?? 0) > 0
            && (int) ($participation->set?->physical_participations ?? 0) <= 0;
    }

    protected function isCollectedOrReservedOnline(Participation $participation): bool
    {
        if ($participation->collected_at || $participation->donated_at || $participation->status === 'pagada') {
            return true;
        }

        $reservedIds = ParticipationCollection::reservedParticipationIds();

        if (in_array($participation->id, $reservedIds, true)) {
            return true;
        }

        return ParticipationCollectionItem::query()
            ->where('participation_id', $participation->id)
            ->whereHas('collection', fn ($q) => $q->whereIn('status', ParticipationCollection::COLLECTED_STATUSES))
            ->exists();
    }

    /**
     * @return array{cobrable: bool, payment_blocked: bool, block_reason: ?string, user_message: ?string}
     */
    protected function blocked(?string $reason, ?string $messageTemplate, ?float $prizeAmount): array
    {
        $message = $messageTemplate ?? EntityLotteryPrizeSetting::DEFAULT_BLOCKED_MESSAGE;

        return [
            'cobrable' => false,
            'payment_blocked' => true,
            'block_reason' => $reason,
            'user_message' => $this->formatUserMessage($message, $prizeAmount),
        ];
    }

    protected function formatUserMessage(?string $template, ?float $prizeAmount): ?string
    {
        if ($template === null || $template === '') {
            return null;
        }

        $amount = $prizeAmount !== null
            ? number_format($prizeAmount, 2, ',', '.')
            : '—';

        return str_replace('{amount}', $amount, $template);
    }

    protected function presencialContactMessage(EntityLotteryPrizeSetting $setting): ?string
    {
        if ($setting->presencial_contact_text) {
            return $setting->presencial_contact_text;
        }

        $schedule = trim((string) $setting->presencial_contact_schedule);
        $parts = array_filter([
            $setting->presencial_contact_address,
            $setting->presencial_contact_city,
            $setting->presencial_contact_province,
            $schedule !== '' ? 'Horario: '.$schedule : null,
            $setting->presencial_contact_phone ? 'Tel: '.$setting->presencial_contact_phone : null,
            $setting->presencial_contact_email ? 'Email: '.$setting->presencial_contact_email : null,
            $setting->presencial_contact_notes,
        ]);

        if ($parts === []) {
            return 'La entidad está organizando los horarios para pagar los premios.';
        }

        if ($schedule === '') {
            $parts[] = 'La entidad está organizando los horarios para pagar los premios.';
        }

        return implode("\n", $parts);
    }

    /**
     * @return array<string, string|null>
     */
    protected function defaultContactFromEntity(Entity $entity): array
    {
        return [
            'presencial_contact_address' => $entity->address,
            'presencial_contact_city' => $entity->city,
            'presencial_contact_province' => $entity->province,
            'presencial_contact_phone' => $entity->phone,
            'presencial_contact_email' => $entity->email,
            'presencial_contact_notes' => $entity->comments,
        ];
    }

    protected function log(
        EntityLotteryPrizeSetting $setting,
        string $event,
        array $payload = [],
        ?int $userId = null
    ): void {
        EntityLotteryPrizeActivationLog::query()->create([
            'entity_lottery_prize_setting_id' => $setting->id,
            'event' => $event,
            'payload' => $payload,
            'user_id' => $userId,
            'created_at' => now(),
        ]);
    }
}
