<?php

namespace App\Services;

use App\Mail\SellerDeadlineReminderMail;
use App\Models\LotteryDeadlineReminderLog;
use App\Models\Participation;
use App\Models\Seller;
use App\Models\Set;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SellerDeadlineReminderService
{
    public const REMINDER_DAYS = LotteryDeadlineReminderService::REMINDER_DAYS;

    public function __construct(
        private readonly AppInboxNotificationService $inboxService
    ) {}

    /**
     * @return array{contexts: int, sent_emails: int, sent_pushes: int, skipped: int}
     */
    public function run(?Carbon $today = null, bool $dryRun = false): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $contexts = 0;
        $sentEmails = 0;
        $sentPushes = 0;
        $skipped = 0;

        $sets = Set::query()
            ->with(['entity.manager.user', 'reserve.lottery'])
            ->where('status', 1)
            ->whereNotNull('deadline_date')
            ->whereDate('deadline_date', '>=', $today->toDateString())
            ->whereHas('reserve.lottery', fn ($q) => $q->where('status', 1))
            ->get();

        foreach ($sets as $set) {
            $deadline = Carbon::parse($set->deadline_date)->startOfDay();
            $daysBefore = (int) $today->diffInDays($deadline, false);
            if (! in_array($daysBefore, self::REMINDER_DAYS, true)) {
                continue;
            }

            $entity = $set->entity;
            $lottery = $set->reserve?->lottery;
            if (! $entity || ! $lottery) {
                continue;
            }

            $countsBySeller = Participation::query()
                ->where('set_id', $set->id)
                ->where('status', 'asignada')
                ->whereNotNull('seller_id')
                ->selectRaw('seller_id, COUNT(*) as total')
                ->groupBy('seller_id')
                ->pluck('total', 'seller_id');

            foreach ($countsBySeller as $sellerId => $pendingCount) {
                if ((int) $pendingCount <= 0) {
                    continue;
                }

                $seller = Seller::with('user')->where('status', Seller::STATUS_ACTIVE)->find($sellerId);
                if (! $seller) {
                    continue;
                }

                $contexts++;
                $sellerName = $seller->full_name ?: ($seller->display_email ?? $seller->email ?? 'Vendedor');
                $deadlineLabel = $deadline->format('d/m/Y');
                $dayText = $daysBefore === 0
                    ? "Hoy es el último día ({$deadlineLabel})"
                    : ($daysBefore === 1 ? "Queda 1 día ({$deadlineLabel})" : "Quedan {$daysBefore} días ({$deadlineLabel})");
                $message = "{$dayText} para devolver las {$pendingCount} participaciones pendientes del set {$set->set_name} ({$entity->name}).";

                $context = [
                    'entity_id' => $entity->id,
                    'lottery_id' => $lottery->id,
                    'set_id' => $set->id,
                    'seller_id' => $seller->id,
                    'entity_name' => $entity->name,
                    'set_name' => $set->set_name,
                    'seller_name' => $sellerName,
                    'days_before' => $daysBefore,
                    'deadline_label' => $deadlineLabel,
                    'pending_count' => (int) $pendingCount,
                    'message' => $message,
                ];

                // 1. Push + Notificación in-app al vendedor
                $pushChannel = "seller_push_{$seller->id}_{$set->id}";
                $sellerUserId = (int) ($seller->user_id ?? 0);
                if ($sellerUserId > 0) {
                    if ($this->wasAlreadySent($entity->id, $lottery->id, $daysBefore, $pushChannel, (string) $sellerUserId, $today)) {
                        $skipped++;
                    } elseif ($dryRun) {
                        $sentPushes++;
                    } else {
                        try {
                            $this->inboxService->notifyUser(
                                recipientUserId: $sellerUserId,
                                entityId: (int) $entity->id,
                                administrationId: $entity->administration_id ? (int) $entity->administration_id : null,
                                senderId: (int) ($entity->manager?->user_id ?? $sellerUserId),
                                kind: 'aviso_fecha_limite_vendedor',
                                title: $daysBefore === 0 ? 'Último día de devolución' : 'Aviso fecha límite devolución',
                                message: $message,
                                meta: [
                                    'rol_context' => 'vendedor',
                                    'seller_id' => (int) $seller->id,
                                    'set_id' => (int) $set->id,
                                    'days_before' => $daysBefore,
                                ],
                                sendPush: true,
                            );
                            $this->logSent($entity->id, $lottery->id, $daysBefore, $pushChannel, (string) $sellerUserId, $today);
                            $sentPushes++;
                        } catch (\Throwable $e) {
                            Log::warning('Push seller deadline reminder: '.$e->getMessage());
                        }
                    }
                }

                // 2. Emails: vendedor siempre; en los 2 últimos avisos (1 y 0 días antes), también gestor y cuenta de control de la entidad
                $emailTargets = [];
                $sellerEmail = trim((string) ($seller->display_email ?? $seller->email ?? ''));
                if ($sellerEmail !== '') {
                    $emailTargets["seller_email_{$seller->id}_{$set->id}"] = ['email' => $sellerEmail, 'type' => 'seller'];
                }

                if (in_array($daysBefore, [1, 0], true)) {
                    $managerEmail = trim((string) ($entity->manager?->user?->email ?? ''));
                    if ($managerEmail !== '' && $managerEmail !== $sellerEmail) {
                        $emailTargets["seller_mgr_email_{$seller->id}_{$set->id}"] = ['email' => $managerEmail, 'type' => 'entity_manager'];
                    }
                    $entityControlEmail = trim((string) ($entity->email ?? ''));
                    if ($entityControlEmail !== '' && $entityControlEmail !== $sellerEmail && $entityControlEmail !== $managerEmail) {
                        $emailTargets["seller_ctrl_email_{$seller->id}_{$set->id}"] = ['email' => $entityControlEmail, 'type' => 'entity_control'];
                    }
                }

                foreach ($emailTargets as $channel => $target) {
                    if ($this->wasAlreadySent($entity->id, $lottery->id, $daysBefore, $channel, $target['email'], $today)) {
                        $skipped++;
                        continue;
                    }
                    if ($dryRun) {
                        $sentEmails++;
                        continue;
                    }

                    try {
                        Mail::to($target['email'])->send(new SellerDeadlineReminderMail($context, $target['type']));
                        $this->logSent($entity->id, $lottery->id, $daysBefore, $channel, $target['email'], $today);
                        $sentEmails++;
                    } catch (\Throwable $e) {
                        Log::warning('Email seller deadline reminder: '.$e->getMessage());
                    }
                }
            }
        }

        return [
            'contexts' => $contexts,
            'sent_emails' => $sentEmails,
            'sent_pushes' => $sentPushes,
            'skipped' => $skipped,
        ];
    }

    private function wasAlreadySent(int $entityId, int $lotteryId, int $daysBefore, string $channel, string $recipient, Carbon $today): bool
    {
        return LotteryDeadlineReminderLog::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->where('days_before', $daysBefore)
            ->where('channel', $channel)
            ->where('recipient', $recipient)
            ->whereDate('reminded_on', $today->toDateString())
            ->exists();
    }

    private function logSent(int $entityId, int $lotteryId, int $daysBefore, string $channel, string $recipient, Carbon $today): void
    {
        LotteryDeadlineReminderLog::create([
            'entity_id' => $entityId,
            'lottery_id' => $lotteryId,
            'days_before' => $daysBefore,
            'channel' => $channel,
            'recipient' => $recipient,
            'reminded_on' => $today->toDateString(),
            'sent_at' => now(),
        ]);
    }
}
