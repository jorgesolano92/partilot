<?php

namespace App\Services;

use App\Mail\ScrutinyPrizeSummaryToAdministrationMail;
use App\Mail\ScrutinyPrizeSummaryToEntityMail;
use App\Models\AdministrationLotteryScrutiny;
use App\Models\Entity;
use App\Models\EntityLotteryPrizeActivationLog;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\Manager;
use App\Models\PartilotBillingSetting;
use App\Models\ScrutinyDetailedResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ScrutinyPrizeNotificationService
{
    public function __construct(
        private readonly EntityLotteryPrizePaymentService $prizePaymentService
    ) {}

    /**
     * Envía las comunicaciones oficiales tras guardar el escrutinio:
     * 1) A la Administración de Lotería: total de premios a abonar a cada Entidad.
     * 2) A cada Entidad premiada: total a cobrar de la Administración y, según escenario,
     *    instrucciones de ingreso a PARTILOT (IBAN + concepto) o confirmación de pago presencial.
     */
    public function sendAfterScrutinySaved(AdministrationLotteryScrutiny $scrutiny): void
    {
        if (! $scrutiny->is_saved) {
            return;
        }

        $scrutiny->loadMissing(['administration', 'lottery']);
        $administration = $scrutiny->administration;
        $lottery = $scrutiny->lottery;

        if (! $administration || ! $lottery) {
            return;
        }

        $detailedRows = ScrutinyDetailedResult::query()
            ->where('scrutiny_id', $scrutiny->id)
            ->where('total_participations', '>', 0)
            ->where('premio_total', '>', 0)
            ->with(['entity', 'set'])
            ->get();

        if ($detailedRows->isEmpty()) {
            return;
        }

        $partilotBank = $this->resolvePartilotBankDetails();

        $entitySummaries = [];
        $grandTotalPrize = 0.0;

        foreach ($detailedRows->groupBy('entity_id') as $entityId => $rows) {
            /** @var Entity|null $entity */
            $entity = $rows->first()?->entity;
            if (! $entity) {
                continue;
            }

            $entityTotal = round((float) $rows->sum('premio_total'), 2);
            if ($entityTotal <= 0) {
                continue;
            }

            $grandTotalPrize = round($grandTotalPrize + $entityTotal, 2);

            $lines = [];
            foreach ($rows as $row) {
                $set = $row->set;
                $isDigitalOnly = $set && ((int) ($set->digital_participations ?? 0) > 0) && ((int) ($set->physical_participations ?? 0) <= 0);
                $isPhysicalOnly = $set && ((int) ($set->physical_participations ?? 0) > 0) && ((int) ($set->digital_participations ?? 0) <= 0);
                $typeLabel = $isDigitalOnly ? 'Digital' : ($isPhysicalOnly ? 'Físico' : 'Mixto');

                $lines[] = [
                    'set_name' => $set?->set_name ?? ('Set #'.$row->set_id),
                    'type_label' => $typeLabel,
                    'winning_number' => $row->winning_number,
                    'participations' => (int) $row->total_participations,
                    'premio_por_participacion' => round((float) $row->premio_por_participacion, 2),
                    'subtotal' => round((float) $row->premio_total, 2),
                ];
            }

            $setting = EntityLotteryPrizeSetting::query()
                ->where('entity_id', (int) $entityId)
                ->where('lottery_id', (int) $lottery->id)
                ->first();

            $entitySummaries[] = [
                'entity_id' => (int) $entityId,
                'entity_name' => $entity->name ?? ('Entidad #'.$entityId),
                'entity_nif' => trim((string) ($entity->nif_cif ?? '')) ?: '—',
                'total_prize' => $entityTotal,
                'mode_label' => $setting?->modeLabel() ?? 'Pendiente de definir',
                'lines' => $lines,
            ];

            if ($setting) {
                $this->notifyEntityIfNeeded($scrutiny, $entity, $administration, $lottery, $setting, $partilotBank);
            }
        }

        if ($entitySummaries !== []) {
            usort($entitySummaries, fn ($a, $b) => strcmp((string) $a['entity_name'], (string) $b['entity_name']));
            $this->notifyAdministration($scrutiny, $administration, $lottery, $entitySummaries, $grandTotalPrize);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $entitySummaries
     */
    protected function notifyAdministration(
        AdministrationLotteryScrutiny $scrutiny,
        \App\Models\Administration $administration,
        \App\Models\Lottery $lottery,
        array $entitySummaries,
        float $grandTotalPrize
    ): void {
        $primaryManager = Manager::query()
            ->where('administration_id', $administration->id)
            ->where('is_primary', true)
            ->with('user')
            ->first();

        $recipients = $this->uniqueEmails([
            $primaryManager?->user?->email,
            $administration->email,
        ]);

        if ($recipients === []) {
            return;
        }

        $recipientName = trim((string) (($primaryManager?->user?->name ?? '') . ' ' . ($primaryManager?->user?->last_name ?? '')));
        if ($recipientName === '') {
            $recipientName = $administration->name ?? 'Administración de Lotería';
        }

        $panelUrl = route('lottery.show-administration-scrutiny', [
            'lottery' => $lottery->id,
            'administration' => $administration->id,
        ]);

        foreach ($recipients as $email) {
            try {
                Mail::to($email)->send(new ScrutinyPrizeSummaryToAdministrationMail(
                    scrutiny: $scrutiny,
                    administration: $administration,
                    lottery: $lottery,
                    recipientName: $recipientName,
                    entitySummaries: $entitySummaries,
                    grandTotalPrize: $grandTotalPrize,
                    panelUrl: $panelUrl,
                ));
            } catch (\Throwable $e) {
                Log::warning('Error enviando correo post-escrutinio a administración', [
                    'scrutiny_id' => $scrutiny->id,
                    'administration_id' => $administration->id,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param array<string, string> $partilotBank
     */
    protected function notifyEntityIfNeeded(
        AdministrationLotteryScrutiny $scrutiny,
        Entity $entity,
        \App\Models\Administration $administration,
        \App\Models\Lottery $lottery,
        EntityLotteryPrizeSetting $setting,
        array $partilotBank
    ): void {
        $alreadySent = EntityLotteryPrizeActivationLog::query()
            ->where('entity_lottery_prize_setting_id', $setting->id)
            ->where('event', 'scrutiny_emails_sent')
            ->get()
            ->contains(fn (EntityLotteryPrizeActivationLog $log) => (int) ($log->payload['scrutiny_id'] ?? 0) === (int) $scrutiny->id);

        if ($alreadySent) {
            return;
        }

        $entity->loadMissing('manager.user');
        $managerUser = $entity->manager?->user;

        $recipients = $this->uniqueEmails([
            $managerUser?->email,
            $entity->email,
        ]);

        if ($recipients === []) {
            return;
        }

        $recipientName = trim((string) (($managerUser?->name ?? '') . ' ' . ($managerUser?->last_name ?? '')));
        if ($recipientName === '') {
            $recipientName = $entity->name ?? 'Entidad';
        }

        $breakdown = $this->prizePaymentService->buildFundsCalculationBreakdown($setting);
        $scenarioCode = $this->resolveScenarioCode($setting, $breakdown);
        $depositConcept = sprintf('PREMIOS-S%d-E%d', (int) $lottery->id, (int) $entity->id);
        $presencialContact = $this->prizePaymentService->presencialContactPayload($setting);
        $panelUrl = url('/entity-prize-funds');

        foreach ($recipients as $email) {
            try {
                Mail::to($email)->send(new ScrutinyPrizeSummaryToEntityMail(
                    scrutiny: $scrutiny,
                    entity: $entity,
                    administration: $administration,
                    lottery: $lottery,
                    setting: $setting,
                    recipientName: $recipientName,
                    scenarioCode: $scenarioCode,
                    breakdown: $breakdown,
                    partilotBank: $partilotBank,
                    depositConcept: $depositConcept,
                    presencialContact: $presencialContact,
                    panelUrl: $panelUrl,
                ));
            } catch (\Throwable $e) {
                Log::warning('Error enviando correo post-escrutinio a entidad', [
                    'scrutiny_id' => $scrutiny->id,
                    'entity_id' => $entity->id,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        EntityLotteryPrizeActivationLog::query()->create([
            'entity_lottery_prize_setting_id' => $setting->id,
            'event' => 'scrutiny_emails_sent',
            'payload' => [
                'scrutiny_id' => (int) $scrutiny->id,
                'scenario' => $scenarioCode,
                'total_scrutiny_prize' => (float) ($breakdown['total_scrutiny_prize'] ?? 0),
                'total_partilot_required' => (float) ($breakdown['total_partilot_required'] ?? 0),
                'recipients' => $recipients,
            ],
            'user_id' => $scrutiny->saved_by,
            'created_at' => now(),
        ]);

        if ($setting->contract_status === EntityLotteryPrizeSetting::CONTRACT_PENDING) {
            try {
                $this->prizePaymentService->sendContractInvitation(
                    $setting->fresh(),
                    (int) ($scrutiny->saved_by ?? auth()->id() ?? 0)
                );
            } catch (\Throwable $e) {
                Log::warning('Error enviando contrato automático tras escrutinio', [
                    'scrutiny_id' => $scrutiny->id,
                    'entity_id' => $entity->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Reenvía manualmente el correo post-escrutinio (instrucciones de ingreso / resumen) a la entidad.
     *
     * @return array{recipients: array<int, string>, scrutiny_id: int}
     */
    public function resendEntitySummary(EntityLotteryPrizeSetting $setting, ?int $userId = null): array
    {
        $setting->loadMissing(['entity.manager.user', 'entity.administration', 'lottery']);
        $entity = $setting->entity;
        $lottery = $setting->lottery;
        $administration = $entity?->administration;

        if (! $entity || ! $lottery || ! $administration) {
            throw new \InvalidArgumentException('Faltan datos de entidad, sorteo o administración.');
        }

        $scrutiny = AdministrationLotteryScrutiny::query()
            ->where('administration_id', $administration->id)
            ->where('lottery_id', $lottery->id)
            ->where('is_saved', true)
            ->latest('id')
            ->first();

        if (! $scrutiny) {
            throw new \InvalidArgumentException('No existe un escrutinio confirmado para este sorteo y administración.');
        }

        $managerUser = $entity->manager?->user;
        $recipients = $this->uniqueEmails([
            $managerUser?->email,
            $entity->email,
        ]);

        if ($recipients === []) {
            throw new \InvalidArgumentException('La entidad no tiene email configurado para enviar el correo.');
        }

        $recipientName = trim((string) (($managerUser?->name ?? '').' '.($managerUser?->last_name ?? '')));
        if ($recipientName === '') {
            $recipientName = $entity->name ?? 'Entidad';
        }

        $breakdown = $this->prizePaymentService->buildFundsCalculationBreakdown($setting);
        $scenarioCode = $this->resolveScenarioCode($setting, $breakdown);
        $depositConcept = sprintf('PREMIOS-S%d-E%d', (int) $lottery->id, (int) $entity->id);
        $presencialContact = $this->prizePaymentService->presencialContactPayload($setting);
        $partilotBank = $this->resolvePartilotBankDetails();
        $panelUrl = url('/entity-prize-funds');

        foreach ($recipients as $email) {
            Mail::to($email)->send(new ScrutinyPrizeSummaryToEntityMail(
                scrutiny: $scrutiny,
                entity: $entity,
                administration: $administration,
                lottery: $lottery,
                setting: $setting,
                recipientName: $recipientName,
                scenarioCode: $scenarioCode,
                breakdown: $breakdown,
                partilotBank: $partilotBank,
                depositConcept: $depositConcept,
                presencialContact: $presencialContact,
                panelUrl: $panelUrl,
            ));
        }

        EntityLotteryPrizeActivationLog::query()->create([
            'entity_lottery_prize_setting_id' => $setting->id,
            'event' => 'scrutiny_email_resent',
            'payload' => [
                'scrutiny_id' => (int) $scrutiny->id,
                'scenario' => $scenarioCode,
                'recipients' => $recipients,
            ],
            'user_id' => $userId,
            'created_at' => now(),
        ]);

        return [
            'recipients' => $recipients,
            'scrutiny_id' => (int) $scrutiny->id,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function resolvePartilotBankDetails(): array
    {
        $billing = PartilotBillingSetting::current();

        return [
            'holder' => trim((string) ($billing->company_name ?? '')) ?: 'PARTILOT S.L.',
            'nif_cif' => trim((string) ($billing->nif_cif ?? '')),
            'iban' => trim((string) ($billing->bank_account ?? '')),
        ];
    }

    /**
     * @param array<string, mixed> $breakdown
     */
    protected function resolveScenarioCode(EntityLotteryPrizeSetting $setting, array $breakdown): string
    {
        $required = round((float) ($breakdown['total_partilot_required'] ?? $setting->funds_required_amount ?? 0), 2);

        if ($setting->isModeOnline()) {
            if ($setting->isOnlinePayerEntity()) {
                return 'online_entity';
            }

            return $required > 0 ? 'online_partilot' : 'no_deposit_required';
        }

        if ($setting->isModePresencial() && $setting->has_sold_digital_participations && $required > 0) {
            return 'presencial_with_digital';
        }

        return 'presencial_only';
    }

    /**
     * @param array<int, string|null> $candidates
     * @return array<int, string>
     */
    protected function uniqueEmails(array $candidates): array
    {
        $emails = [];
        foreach ($candidates as $candidate) {
            $clean = strtolower(trim((string) $candidate));
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $emails[$clean] = $clean;
            }
        }

        return array_values($emails);
    }
}
