<?php

namespace App\Services;

use App\Mail\EconomicPaymentDeadlineReminderMail;
use App\Models\DevolutionPayment;
use App\Models\Entity;
use App\Models\Lottery;
use App\Models\LotteryDeadlineAdminDecision;
use App\Models\LotteryDeadlineReminderLog;
use App\Models\Participation;
use App\Models\Set;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EconomicPaymentDeadlineReminderService
{
    /** Fecha límite de pago económico = 2 días antes de la celebración del sorteo. */
    public const DAYS_BEFORE_DRAW = 2;

    /** Avisos por email: 2 días antes de la fecha límite (4d antes del sorteo) y el día límite (2d antes del sorteo). */
    public const REMINDER_DAYS = [2, 0];

    public const CHANNEL_EMAIL_ENTITY = 'econ_email_entity';

    public const CHANNEL_EMAIL_MANAGER = 'econ_email_manager';

    public const CHANNEL_EMAIL_ADMIN = 'econ_email_admin';

    public const CHANNEL_MODAL = 'econ_modal';

    /** @var array<string, Collection<int, array<string, mixed>>> */
    private array $cachedContexts = [];

    public function resolvePaymentDeadline(Lottery $lottery): ?Carbon
    {
        if (! $lottery->draw_date) {
            return null;
        }

        $daysBeforeDraw = max(1, (int) config('lottery.economic_payment_deadline.days_before_draw', self::DAYS_BEFORE_DRAW));

        return $lottery->draw_date->copy()->startOfDay()->subDays($daysBeforeDraw);
    }

    /**
     * Calcula el importe económico pendiente de pago (sin donativo) de una entidad hacia su administración.
     *
     * @return array{expected_amount: float, paid_amount: float, pending_amount: float, active_participations_count: int}
     */
    public function calculatePendingEconomicAmount(Entity $entity, Lottery $lottery, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();

        $sets = Set::query()
            ->where('entity_id', $entity->id)
            ->where('status', 1)
            ->whereHas('reserve', function ($query) use ($lottery) {
                $query->where('lottery_id', $lottery->id)->where('status', 1);
            })
            ->get();

        if ($sets->isEmpty()) {
            return [
                'expected_amount' => 0.0,
                'paid_amount' => 0.0,
                'pending_amount' => 0.0,
                'active_participations_count' => 0,
            ];
        }

        $expected = 0.0;
        $activeCount = 0;

        foreach ($sets as $set) {
            $unitPrice = $set->administrationLiquidationUnitPrice();

            // Participaciones vendidas o pagadas (físicas y digitales)
            $soldCount = Participation::query()
                ->where('entity_id', $entity->id)
                ->where('set_id', $set->id)
                ->whereIn('status', ['vendida', 'pagada'])
                ->count();

            // Si la fecha límite de devolución ya venció, las físicas no devueltas también generan deuda
            $effectiveDevolutionDeadline = $set->deadline_date
                ? Carbon::parse($set->deadline_date)->startOfDay()
                : ($lottery->deadline_date ? $lottery->deadline_date->copy()->startOfDay() : null);

            $unreturnedPhysicalCount = 0;
            if ($effectiveDevolutionDeadline && $effectiveDevolutionDeadline->lt($asOf)) {
                $unreturnedPhysicalCount = Participation::query()
                    ->where('entity_id', $entity->id)
                    ->where('set_id', $set->id)
                    ->whereIn('status', ['disponible', 'asignada'])
                    ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                    ->count();
            }

            $billableCount = $soldCount + $unreturnedPhysicalCount;
            $activeCount += $billableCount;
            $expected += $billableCount * $unitPrice;
        }

        $paid = (float) DevolutionPayment::query()
            ->whereHas('devolution', function ($q) use ($entity, $lottery) {
                $q->where('entity_id', $entity->id)
                    ->where('lottery_id', $lottery->id)
                    ->whereNull('seller_id');
            })
            ->sum('amount');

        $expected = round($expected, 2);
        if ($expected > 0.009) {
            $ticketPrice = (float) ($lottery->ticket_price ?? 0);
            if ($ticketPrice <= 0) {
                $ticketPrice = 20.0;
            }
            $expected = round(ceil(($expected - 0.0001) / $ticketPrice) * $ticketPrice, 2);
        }
        $paid = round($paid, 2);
        $pending = max(0.0, round($expected - $paid, 2));

        return [
            'expected_amount' => $expected,
            'paid_amount' => $paid,
            'pending_amount' => $pending,
            'active_participations_count' => $activeCount,
        ];
    }

    /**
     * @param  array<int, int>|null  $entityIds
     * @return Collection<int, array<string, mixed>>
     */
    public function collectContexts(?Carbon $today = null, ?array $entityIds = null, bool $includeOverdueBeforeDraw = false): Collection
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $cacheKey = $today->toDateString()
            .'|'.($includeOverdueBeforeDraw ? '1' : '0')
            .'|'.($entityIds === null ? '*' : implode(',', collect($entityIds)->map(fn ($id) => (int) $id)->unique()->sort()->all()));

        if (isset($this->cachedContexts[$cacheKey])) {
            return $this->cachedContexts[$cacheKey];
        }

        $contexts = collect();
        if ($entityIds === []) {
            return $this->cachedContexts[$cacheKey] = $contexts;
        }

        $lotteries = Lottery::query()
            ->where('status', 1)
            ->whereNotNull('draw_date')
            ->whereDate('draw_date', '>=', $today->toDateString())
            ->get();

        foreach ($lotteries as $lottery) {
            $paymentDeadline = $this->resolvePaymentDeadline($lottery);
            if (! $paymentDeadline) {
                continue;
            }

            $daysBefore = (int) $today->diffInDays($paymentDeadline, false);
            $matchesDay = in_array($daysBefore, self::REMINDER_DAYS, true)
                || ($includeOverdueBeforeDraw && $daysBefore <= 0);

            if (! $matchesDay) {
                continue;
            }

            $entities = Entity::query()
                ->where('status', 1)
                ->when($entityIds !== null, fn ($q) => $q->whereIn('id', $entityIds))
                ->whereHas('reserves', function ($q) use ($lottery) {
                    $q->where('lottery_id', $lottery->id)->where('status', 1);
                })
                ->with(['administration', 'manager.user'])
                ->get();

            foreach ($entities as $entity) {
                if (LotteryDeadlineAdminDecision::hasDecision((int) $entity->id, (int) $lottery->id)) {
                    continue;
                }

                $amounts = $this->calculatePendingEconomicAmount($entity, $lottery, $today);
                if ($amounts['pending_amount'] <= 0.009) {
                    continue;
                }

                $contexts->push([
                    'key' => $this->alertKey((int) $entity->id, (int) $lottery->id, max(0, $daysBefore)),
                    'context_type' => 'economic_payment',
                    'entity_id' => (int) $entity->id,
                    'lottery_id' => (int) $lottery->id,
                    'entity_name' => $entity->name,
                    'lottery_name' => $lottery->displayLabel(),
                    'days_before' => $daysBefore,
                    'payment_deadline' => $paymentDeadline,
                    'payment_deadline_label' => $paymentDeadline->format('d/m/Y'),
                    'draw_date_label' => $lottery->draw_date->format('d/m/Y'),
                    'expected_amount' => $amounts['expected_amount'],
                    'paid_amount' => $amounts['paid_amount'],
                    'pending_economic_amount' => $amounts['pending_amount'],
                    'active_participations_count' => $amounts['active_participations_count'],
                    'entity' => $entity,
                    'lottery' => $lottery,
                ]);
            }
        }

        return $this->cachedContexts[$cacheKey] = $contexts->sortBy([
            ['days_before', 'asc'],
            ['entity_name', 'asc'],
        ])->values();
    }

    /**
     * @return array{contexts: int, sent: int, skipped: int}
     */
    public function runEmailReminders(?Carbon $today = null, bool $dryRun = false): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $contexts = $this->collectContexts($today, null, false);
        $sent = 0;
        $skipped = 0;

        foreach ($contexts as $context) {
            /** @var Entity $entity */
            $entity = $context['entity'];
            $daysBefore = (int) $context['days_before'];

            $targets = [];

            $entityEmail = trim((string) ($entity->email ?? ''));
            if ($entityEmail !== '') {
                $targets[self::CHANNEL_EMAIL_ENTITY] = ['email' => $entityEmail, 'type' => 'entity'];
            }

            $managerEmail = trim((string) ($entity->manager?->user?->email ?? ''));
            if ($managerEmail !== '' && $managerEmail !== $entityEmail) {
                $targets[self::CHANNEL_EMAIL_MANAGER] = ['email' => $managerEmail, 'type' => 'entity'];
            }

            $adminEmail = trim((string) ($entity->administration?->email ?? ''));
            if ($adminEmail !== '') {
                $targets[self::CHANNEL_EMAIL_ADMIN] = ['email' => $adminEmail, 'type' => 'administration'];
            }

            foreach ($targets as $channel => $target) {
                if ($this->wasAlreadySent(
                    (int) $context['entity_id'],
                    (int) $context['lottery_id'],
                    $daysBefore,
                    $channel,
                    $target['email'],
                    $today
                )) {
                    $skipped++;
                    continue;
                }

                if ($dryRun) {
                    $sent++;
                    continue;
                }

                try {
                    $mailContext = $context;
                    $mailContext['message'] = $this->buildMessage($context, $target['type']);

                    Mail::to($target['email'])->send(new EconomicPaymentDeadlineReminderMail($mailContext, $target['type']));

                    LotteryDeadlineReminderLog::create([
                        'entity_id' => $context['entity_id'],
                        'lottery_id' => $context['lottery_id'],
                        'days_before' => $daysBefore,
                        'channel' => $channel,
                        'recipient' => $target['email'],
                        'reminded_on' => $today->toDateString(),
                        'sent_at' => now(),
                    ]);

                    $sent++;
                } catch (\Throwable $e) {
                    Log::warning('Error enviando aviso de fecha límite de pago económico: '.$e->getMessage());
                }
            }
        }

        return [
            'contexts' => $contexts->count(),
            'sent' => $sent,
            'skipped' => $skipped,
        ];
    }

    /**
     * Alertas modales informativas (2 días antes de la fecha límite de pago para entidad y administración).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getModalAlertsForUser(User $user): array
    {
        if ($user->isSeller() || $user->isPrintShop()) {
            return [];
        }

        if (! $user->isAdministration() && ! $user->isEntity() && ! $user->isSuperAdmin()) {
            return [];
        }

        $accessibleEntityIds = $user->accessibleEntityIds();
        if ($accessibleEntityIds === []) {
            return [];
        }

        $today = now()->startOfDay();
        $recipientType = $user->isAdministration() ? 'administration' : 'entity';

        return $this->collectContexts($today, $user->isSuperAdmin() ? null : $accessibleEntityIds, false)
            ->filter(function (array $context) use ($user, $accessibleEntityIds, $today) {
                if (! in_array((int) $context['entity_id'], $accessibleEntityIds, true)) {
                    return false;
                }

                // Para administración el día 0 se muestra el modal obligatorio de decisión, no el informativo
                if ($user->isAdministration() && ! $user->isSuperAdmin() && (int) $context['days_before'] === 0) {
                    return false;
                }

                return ! $this->wasAlreadySent(
                    (int) $context['entity_id'],
                    (int) $context['lottery_id'],
                    max(0, (int) $context['days_before']),
                    self::CHANNEL_MODAL,
                    (string) $user->id,
                    $today
                );
            })
            ->map(function (array $context) use ($recipientType) {
                return [
                    'key' => $context['key'],
                    'entity_id' => $context['entity_id'],
                    'lottery_id' => $context['lottery_id'],
                    'entity_name' => $context['entity_name'],
                    'lottery_name' => $context['lottery_name'],
                    'days_before' => $context['days_before'],
                    'deadline_label' => $context['payment_deadline_label'],
                    'pending_count' => $context['active_participations_count'],
                    'seller_pending_amount' => 0,
                    'pending_economic_amount' => $context['pending_economic_amount'],
                    'message' => $this->buildMessage($context, $recipientType),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Modal de decisión para la administración al vencer la fecha límite de pago (2 días antes del sorteo).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAdminDecisionModalsForUser(User $user): array
    {
        if (! $user->isAdministration() || $user->isSuperAdmin()) {
            return [];
        }

        $accessibleEntityIds = $user->accessibleEntityIds();
        if ($accessibleEntityIds === []) {
            return [];
        }

        $today = now()->startOfDay();

        return $this->collectContexts($today, $accessibleEntityIds, true)
            ->filter(fn (array $c) => (int) $c['days_before'] <= 0)
            ->map(function (array $context) {
                return [
                    'key' => $context['key'],
                    'context_type' => 'economic_payment',
                    'entity_id' => $context['entity_id'],
                    'lottery_id' => $context['lottery_id'],
                    'entity_name' => $context['entity_name'],
                    'lottery_name' => $context['lottery_name'],
                    'deadline_label' => $context['payment_deadline_label'],
                    'draw_date_label' => $context['draw_date_label'],
                    'pending_count' => $context['active_participations_count'],
                    'seller_pending_amount' => 0,
                    'pending_economic_amount' => $context['pending_economic_amount'],
                ];
            })
            ->values()
            ->all();
    }

    public function isAdminDecisionRequired(int $entityId, int $lotteryId): bool
    {
        $today = now()->startOfDay();

        $context = $this->collectContexts($today, [$entityId], true)->first(
            fn (array $c) => (int) $c['entity_id'] === $entityId
                && (int) $c['lottery_id'] === $lotteryId
                && (int) $c['days_before'] <= 0
        );

        return $context !== null;
    }

    /**
     * @param  array<int, string>  $alertKeys
     */
    public function dismissModalAlertsForUser(User $user, array $alertKeys): void
    {
        $econKeys = array_values(array_filter($alertKeys, fn (string $k) => str_starts_with($k, 'econ:')));
        if ($econKeys === []) {
            return;
        }

        $today = now()->startOfDay();
        $contexts = $this->collectContexts($today, null, false)->keyBy('key');

        foreach ($econKeys as $key) {
            $context = $contexts->get($key);
            if (! $context) {
                continue;
            }

            $daysBefore = max(0, (int) $context['days_before']);
            if ($this->wasAlreadySent(
                (int) $context['entity_id'],
                (int) $context['lottery_id'],
                $daysBefore,
                self::CHANNEL_MODAL,
                (string) $user->id,
                $today
            )) {
                continue;
            }

            LotteryDeadlineReminderLog::create([
                'entity_id' => $context['entity_id'],
                'lottery_id' => $context['lottery_id'],
                'days_before' => $daysBefore,
                'channel' => self::CHANNEL_MODAL,
                'recipient' => (string) $user->id,
                'reminded_on' => $today->toDateString(),
                'sent_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function buildMessage(array $context, string $recipientType = 'entity'): string
    {
        $daysBefore = (int) ($context['days_before'] ?? 0);
        $entityName = (string) ($context['entity_name'] ?? 'Entidad');
        $lotteryName = (string) ($context['lottery_name'] ?? 'Sorteo');
        $deadlineLabel = (string) ($context['payment_deadline_label'] ?? '');
        $drawLabel = (string) ($context['draw_date_label'] ?? '');
        $pendingFormatted = number_format((float) ($context['pending_economic_amount'] ?? 0), 2, ',', '.').' €';

        if ($recipientType === 'administration') {
            if ($daysBefore <= 0) {
                return "Hoy ({$deadlineLabel}, 2 días antes del sorteo {$drawLabel}) vence la fecha límite de pago económico de la entidad {$entityName} para el sorteo {$lotteryName}. Importe pendiente de lotería (sin donativo): {$pendingFormatted}. Debes decidir si anulas todas las participaciones (devolviendo la lotería a SELAE y avisando a todos los compradores) o si asumes el riesgo manteniendo las participaciones válidas.";
            }

            return "Quedan {$daysBefore} días para la fecha límite de pago económico ({$deadlineLabel}) de la entidad {$entityName} en el sorteo {$lotteryName} (pendiente: {$pendingFormatted}, sin donativo). Te recomendamos ponerte en contacto con la entidad para recordar el pago de la lotería.";
        }

        if ($daysBefore <= 0) {
            return "Hoy ({$deadlineLabel}) es la fecha límite para hacer efectivo el pago de la lotería del sorteo {$lotteryName} ({$pendingFormatted} sin donativo) a la administración de lotería. Si no se realiza el pago, la administración podrá devolver toda la lotería a SELAE y bloquear/anular todas las participaciones.";
        }

        return "Quedan {$daysBefore} días para la fecha límite de pago económico ({$deadlineLabel}) del sorteo {$lotteryName}. Importe pendiente de lotería (sin donativo): {$pendingFormatted}. Debes hacer efectivo el pago o la administración de lotería podrá decidir devolver toda la lotería a SELAE, bloqueando y anulando todas las participaciones.";
    }

    public function alertKey(int $entityId, int $lotteryId, int $daysBefore): string
    {
        return "econ:{$entityId}:{$lotteryId}:{$daysBefore}";
    }

    private function wasAlreadySent(
        int $entityId,
        int $lotteryId,
        int $daysBefore,
        string $channel,
        string $recipient,
        Carbon $today
    ): bool {
        return LotteryDeadlineReminderLog::query()
            ->where('entity_id', $entityId)
            ->where('lottery_id', $lotteryId)
            ->where('days_before', $daysBefore)
            ->where('channel', $channel)
            ->where('recipient', $recipient)
            ->whereDate('reminded_on', $today->toDateString())
            ->exists();
    }
}
