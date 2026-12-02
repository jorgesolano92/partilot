<?php

namespace App\Console\Commands;

use App\Services\EntityMissingIbanNotificationService;
use App\Services\PrizeFundsReconciliationService;
use Illuminate\Console\Command;

class NotifyMissingEntityIbanCommand extends Command
{
    protected $signature = 'sipart:notify-missing-entity-iban';

    protected $description = 'Envía email y push al gestor principal y gerencia de entidades cuyo plazo de 3 meses ha vencido y no tienen IBAN configurado para cobrar la liquidación.';

    public function handle(
        PrizeFundsReconciliationService $reconciliation,
        EntityMissingIbanNotificationService $notifier
    ): int {
        $items = $reconciliation->listAllForSuperAdmin();
        $notified = 0;

        foreach ($items as $row) {
            $setting = $row['setting'];
            $entity = $setting->entity;

            if (! $entity) {
                continue;
            }
            // Ignorar entidades que pagan de forma presencial y no tienen participaciones digitales vendidas
            if ($setting->prize_payment_mode === 'presencial' && ! $setting->has_sold_digital_participations) {
                continue;
            }
            if ((float) $setting->funds_required_amount <= 0
                && (float) ($row['initial_deposited_amount'] ?? 0) <= 0
                && (float) ($row['donations_amount'] ?? 0) <= 0) {
                continue;
            }
            if (($setting->settlement_status ?: 'pending') !== 'pending') {
                continue;
            }
            if (! $row['is_expired_for_settlement']) {
                continue;
            }
            if ((float) $row['total_to_return_to_entity'] <= 0) {
                continue;
            }

            $ibanClean = preg_replace('/\s+/', '', (string) ($entity->billing_iban ?? ''));
            if (strlen($ibanClean) >= 15) {
                continue;
            }

            if ($setting->iban_reminder_sent_at && $setting->iban_reminder_sent_at->gt(now()->subDays(7))) {
                continue;
            }

            $notifier->notify($setting);
            $notified++;
        }

        $this->info("Recordatorios de IBAN enviados a {$notified} entidad(es).");

        return self::SUCCESS;
    }
}
