<?php

namespace App\Services;

use App\Models\EntityLotteryPrizeSetting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class EntityMissingIbanNotificationService
{
    public function __construct(
        private readonly AppInboxNotificationService $inbox,
        private readonly PrizeFundsReconciliationService $reconciliation
    ) {}

    /**
     * Envía Email + Notificación Push + Aviso In-App al gestor principal y a la gerencia/observadores
     * de la entidad solicitando configurar la cuenta bancaria de ingreso en Liquidación premios.
     *
     * @return array{emails_sent: int, app_notified: int}
     */
    public function notify(EntityLotteryPrizeSetting $setting, ?int $senderUserId = null): array
    {
        $setting->loadMissing(['entity.managers.user:id,name,email', 'lottery']);
        $entity = $setting->entity;
        if (! $entity) {
            return ['emails_sent' => 0, 'app_notified' => 0];
        }

        $row = $this->reconciliation->buildForSetting($setting, false);
        $totalFormatted = number_format((float) $row['total_to_return_to_entity'], 2, ',', '.').' €';
        $donationsFormatted = number_format((float) $row['donations_amount'], 2, ',', '.').' €';
        $unclaimedFormatted = number_format((float) $row['remaining_unclaimed'], 2, ',', '.').' €';
        $lotteryName = $row['lottery_name'] ?: 'Sorteo';
        $url = route('entity-prize-funds.index');

        $entityEmail = trim((string) ($entity->email ?? ''));
        $managerEmails = $entity->managers
            ->map(fn ($m) => trim((string) ($m->contact_email ?: ($m->user?->email ?? ''))))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();

        $allEmails = array_values(array_unique(array_filter(
            array_merge([$entityEmail], $managerEmails),
            fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)
        )));

        $emailsSent = 0;
        if ($allEmails !== []) {
            $primaryTo = array_shift($allEmails);
            try {
                Mail::raw(
                    "Hola {$entity->name},\n\n"
                    ."Ha finalizado el plazo de cobro de 3 meses del sorteo «{$lotteryName}» y Partilot tiene pendiente transferir a vuestra entidad un importe total de {$totalFormatted} "
                    ."(Donaciones: {$donationsFormatted} · Dinero sobrante no cobrado: {$unclaimedFormatted}).\n\n"
                    ."Para poder emitir el pago, el Gestor Principal debe acceder al panel de Partilot → «Liquidación premios» → botón «Cuenta bancaria de ingreso» "
                    ."y confirmar los datos bancarios necesarios (Beneficiario, NIF/CIF e IBAN):\n{$url}\n\n"
                    ."En cuanto confirméis la cuenta bancaria, incluiremos vuestra liquidación en la próxima remesa de pago.\n\n"
                    ."Un saludo,\nEquipo Partilot",
                    function ($m) use ($primaryTo, $allEmails, $entity, $totalFormatted) {
                        $m->to($primaryTo)
                            ->subject("Acción requerida: añade tu cuenta bancaria para recibir {$totalFormatted} - {$entity->name}");
                        if ($allEmails !== []) {
                            $m->cc($allEmails);
                        }
                    }
                );
                $emailsSent = 1 + count($allEmails);
            } catch (\Throwable $e) {
                \Log::warning("Error enviando solicitud de IBAN a entidad #{$entity->id}: ".$e->getMessage());
            }
        }

        $recipientUserIds = $entity->managers
            ->pluck('user_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $senderId = $senderUserId
            ?? (int) (auth()->id() ?? User::where('role', User::ROLE_SUPER_ADMIN)->value('id') ?? 1);

        $appNotified = 0;
        foreach ($recipientUserIds as $uid) {
            try {
                $this->inbox->notifyUser(
                    recipientUserId: $uid,
                    entityId: (int) $entity->id,
                    administrationId: null,
                    senderId: $senderId,
                    kind: 'liquidacion_solicitud_iban_entidad',
                    title: "Añade tu cuenta bancaria para cobrar {$totalFormatted}",
                    message: "Ha finalizado el plazo de 3 meses del sorteo «{$lotteryName}». Partilot tiene {$totalFormatted} listos para liquidar a {$entity->name} (Donaciones: {$donationsFormatted} · Sobrante: {$unclaimedFormatted}). Entra en Liquidación premios → «Cuenta bancaria de ingreso» para confirmar beneficiario, NIF/CIF e IBAN.",
                    meta: [
                        'entity_id' => (int) $entity->id,
                        'prize_setting_id' => (int) $setting->id,
                        'push_title' => "Falta IBAN para cobrar {$totalFormatted}",
                        'push_body' => "Añade la cuenta bancaria de {$entity->name} en Liquidación premios para que Partilot pueda transferirte {$totalFormatted}.",
                    ],
                    sendPush: true,
                );
                $appNotified++;
            } catch (\Throwable $e) {
                \Log::warning("Error enviando push solicitud IBAN user #{$uid}: ".$e->getMessage());
            }
        }

        $setting->update(['iban_reminder_sent_at' => now()]);

        return ['emails_sent' => $emailsSent, 'app_notified' => $appNotified];
    }
}
