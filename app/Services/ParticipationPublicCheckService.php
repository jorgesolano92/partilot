<?php

namespace App\Services;

use App\Models\DesignFormat;
use App\Models\Participation;
use App\Models\Set;
use App\Support\ParticipationTicketReference;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Resolución pública de participación + premio (QR / web partilot.es).
 */
class ParticipationPublicCheckService
{
    /**
     * @return array{success: bool, error: ?string, ticket: ?array}
     */
    public function check(?string $rawRef, ?string $sig = null): array
    {
        if ($rawRef === null || trim($rawRef) === '') {
            return [
                'success' => false,
                'error' => null,
                'ticket' => null,
            ];
        }

        $ref = ParticipationTicketReference::normalize($rawRef);
        if ($authError = ParticipationTicketReference::authenticationError($ref, $sig)) {
            return [
                'success' => false,
                'error' => $authError,
                'ticket' => null,
            ];
        }

        $set = Set::query()
            ->whereNotNull('tickets')
            ->with(['reserve.lottery', 'reserve.entity', 'designFormats'])
            ->get()
            ->first(function (Set $set) use ($ref) {
                if (! is_array($set->tickets)) {
                    return false;
                }
                foreach ($set->tickets as $ticket) {
                    if (isset($ticket['r']) && $ticket['r'] == $ref) {
                        return true;
                    }
                }

                return false;
            });

        if (! $set) {
            return [
                'success' => false,
                'error' => 'No se encontró ninguna participación con esa referencia.',
                'ticket' => null,
            ];
        }

        $participationNumber = $set->participationNumberForReference((string) $ref);

        $participation = Participation::query()
            ->where('set_id', $set->id)
            ->where('participation_number', $participationNumber)
            ->first();

        if (! $participation) {
            return [
                'success' => false,
                'error' => 'No se encontró la participación correspondiente a esa referencia.',
                'ticket' => null,
            ];
        }

        $status = (string) ($participation->status ?? '');
        // Bloquear estados inválidos: anulada, perdida y devuelta (nunca deben mostrar premio).
        $blockedStatuses = ['anulada', 'perdida', 'devuelta'];
        if (in_array($status, $blockedStatuses, true)) {
            if ($status === 'devuelta') {
                return [
                    'success' => false,
                    'status' => 'devuelta',
                    'error' => 'Participación devuelta. Esta participación no entra en el sorteo y no tiene premio.',
                    'ticket' => null,
                ];
            }

            $reason = (string) ($participation->cancellation_reason ?? '');
            $isImpago = $status === 'anulada' && (
                str_contains(mb_strtolower($reason), 'impago')
                || $reason === LotteryDeadlineClosureService::ANNUL_REASON
            );

            return [
                'success' => false,
                'status' => $status,
                'error' => $isImpago
                    ? LotteryDeadlineClosureService::ANNUL_PUBLIC_MESSAGE
                    : 'Esta participación no está disponible para comprobación.',
                'ticket' => null,
            ];
        }

        $reserve = $set->reserve;
        $lottery = $reserve?->lottery;
        $reservedNumbers = $reserve->reservation_numbers ?? [];
        $winningNumbers = count($reservedNumbers) === 1 ? $reservedNumbers : $reservedNumbers;

        $administrationId = (int) ($set->entity?->administration_id ?? $reserve?->entity?->administration_id ?? 0);
        $drawStatus = $this->resolveDrawStatus($lottery, $administrationId > 0 ? $administrationId : null);
        $scrutinyResults = collect();
        $totalPrizeAmount = 0.0;
        $allWinningCategories = [];

        // Solo consultar escrutinio si el sorteo ya se ha celebrado y el escrutinio está guardado definitivamente.
        $totalTaxWithheld = 0.0;
        if ($drawStatus !== 'pending_celebration' && ! empty($winningNumbers)) {
            $queryNumbers = \App\Services\Scrutiny\PrizeTaxService::queryNumberVariants($winningNumbers);
            $taxService = app(\App\Services\Scrutiny\PrizeTaxService::class);
            $playedAmount = (float) ($set->played_amount ?? 0);
            $ticketPrice = (float) ($lottery?->ticket_price ?? 0);

            $scrutinyResults = DB::table('scrutiny_detailed_results')
                ->join('administration_lottery_scrutinies', 'scrutiny_detailed_results.scrutiny_id', '=', 'administration_lottery_scrutinies.id')
                ->whereIn('scrutiny_detailed_results.winning_number', $queryNumbers)
                ->where('scrutiny_detailed_results.set_id', $set->id)
                ->where('administration_lottery_scrutinies.is_scrutinized', true)
                ->where('administration_lottery_scrutinies.is_saved', true)
                ->select('scrutiny_detailed_results.*')
                ->get();

            foreach ($scrutinyResults as $result) {
                $grossPart = round((float) $result->premio_por_participacion, 2);
                $totalPrizeAmount += $grossPart;
                $taxInfo = $taxService->calculateForParticipation($grossPart, $playedAmount, $ticketPrice);
                $totalTaxWithheld += $taxInfo['tax_withheld'];
                $categories = json_decode($result->winning_categories, true);
                if (! is_array($categories)) {
                    continue;
                }
                foreach ($categories as $category) {
                    if (is_array($category) && isset($category['categoria'], $category['premio_decimo'])) {
                        $allWinningCategories[] = $category;
                    } elseif (is_string($category) && trim($category) !== '') {
                        $allWinningCategories[] = [
                            'categoria' => $category,
                            'premio_decimo' => $result->premio_por_decimo ?? 0,
                        ];
                    }
                }
            }
        }

        $totalPrizeAmount = round($totalPrizeAmount, 2);
        $totalTaxWithheld = round($totalTaxWithheld, 2);
        $totalNetPrizeAmount = round($totalPrizeAmount - $totalTaxWithheld, 2);

        if ($drawStatus === 'pending_celebration') {
            $prizeInfo = null;
            $drawStatus = 'pending_celebration';
        } elseif ($scrutinyResults->isEmpty() && $drawStatus === 'pending_results') {
            $prizeInfo = null;
        } elseif ($scrutinyResults->count() > 0) {
            $drawStatus = 'completed';
            $prizePaymentService = app(EntityLotteryPrizePaymentService::class);
            $entityId = (int) ($participation->entity_id ?? $set->entity_id ?? 0);
            $lotteryId = (int) ($lottery?->id ?? 0);
            $setting = ($entityId > 0 && $lotteryId > 0)
                ? $prizePaymentService->getSettings($entityId, $lotteryId)
                : null;
            $gate = $prizePaymentService->evaluateOnlineCollection($participation, $totalPrizeAmount);
            $isPaid = $participation->status === 'pagada'
                || $participation->collected_at !== null
                || $participation->donated_at !== null;
            $presencialContact = ($setting && ($setting->isModePresencial() || ($gate['block_reason'] ?? null) === 'high_decimo_prize'))
                ? $prizePaymentService->presencialContactPayload($setting)
                : null;

            $prizeInfo = [
                'has_won' => true,
                'prize_category' => 'Premio del Escrutinio',
                'prize_amount' => $totalPrizeAmount,
                'prize_tax_withheld' => $totalTaxWithheld,
                'prize_net_amount' => $totalNetPrizeAmount,
                'matching_numbers' => $winningNumbers,
                'winning_categories' => $allWinningCategories,
                'scrutiny_results_count' => $scrutinyResults->count(),
                'prize_collection' => [
                    'is_paid' => $isPaid,
                    'mode' => $setting?->prize_payment_mode,
                    'cobrable' => (bool) ($gate['cobrable'] ?? false),
                    'block_reason' => $gate['block_reason'] ?? null,
                    'user_message' => $gate['user_message'] ?? null,
                    'presencial_contact' => $presencialContact,
                ],
            ];
        } else {
            $drawStatus = 'completed';
            $prizeInfo = [
                'has_won' => false,
                'prize_category' => null,
                'prize_amount' => 0,
                'matching_numbers' => $winningNumbers,
                'winning_categories' => [],
            ];
        }

        $played = (float) ($set->played_amount ?? 0);
        $donation = (float) ($set->donation_amount ?? 0);
        $numberCount = is_array($reservedNumbers) ? count($reservedNumbers) : 0;
        // played_amount = importe jugado POR NÚMERO (como en el alta del set).
        $totalPlayed = $numberCount > 0 ? ($played * $numberCount) : $played;
        $total = $totalPlayed + $donation;
        if ($total <= 0 && isset($set->total_participation_amount)) {
            $total = (float) $set->total_participation_amount;
        }

        $previewImageUrl = url('/comprobar-participaciones/imagen?ref='.urlencode($ref));
        if ($sig) {
            $previewImageUrl .= '&sig='.urlencode($sig);
        }

        $paddedNumbers = [];
        foreach ($reservedNumbers as $number) {
            $paddedNumbers[] = str_pad((string) $number, 5, '0', STR_PAD_LEFT);
        }

        return [
            'success' => true,
            'error' => null,
            'ticket' => [
                'data' => [
                    'participation_code' => $participation->display_participation_code,
                    'participation_number' => $ref,
                    'numbers' => $reservedNumbers,
                    'winning_numbers' => $winningNumbers,
                    'status' => $status,
                ],
                'set' => [
                    'id' => $set->id,
                    'played_amount' => $played,
                    'donation_amount' => $donation,
                    'total_played_amount' => $totalPlayed,
                    'total_amount' => $total,
                    'amount_label' => $this->formatAmountLabel($totalPlayed, $donation, $total),
                    'amount_breakdown' => $this->formatAmountBreakdown($played, $donation, $numberCount),
                    'numbers_count' => $numberCount,
                ],
                'reserve' => [
                    'entity' => [
                        'name' => $reserve->entity->name ?? null,
                    ],
                    'reservation_numbers' => $reservedNumbers,
                    'played_numbers_label' => $numberCount > 1 ? 'Números jugados' : 'Número jugado',
                    'played_numbers_text' => $paddedNumbers !== [] ? implode(', ', $paddedNumbers) : 'N/A',
                ],
                'lottery' => [
                    'name' => $lottery?->displayLabel() ?? ($lottery->name ?? null),
                    'draw_number' => trim((string) ($lottery->name ?? '')) !== ''
                        ? trim((string) $lottery->name)
                        : ($lottery?->displayLabel() ?? null),
                    // Fecha civil (Y-m-d) para evitar desfase UTC → día anterior en el cliente.
                    'draw_date' => $lottery?->draw_date
                        ? Carbon::parse($lottery->draw_date)->timezone(config('app.timezone', 'Europe/Madrid'))->format('Y-m-d')
                        : null,
                    'ticket_price' => $lottery->ticket_price ?? 6,
                ],
                'draw_status' => $drawStatus,
                'preview_image_url' => $previewImageUrl,
                'prize_info' => $prizeInfo,
            ],
        ];
    }

    /**
     * @param  object|null  $lottery
     * @return 'pending_celebration'|'pending_results'|'completed'
     */
    public function resolveDrawStatus($lottery, ?int $administrationId = null): string
    {
        if (! $lottery || empty($lottery->draw_date)) {
            return 'pending_celebration';
        }

        try {
            $drawDay = Carbon::parse($lottery->draw_date)
                ->timezone(config('app.timezone', 'Europe/Madrid'))
                ->startOfDay();
        } catch (\Throwable) {
            return 'pending_celebration';
        }

        if (now()->lt($drawDay)) {
            return 'pending_celebration';
        }

        $lotteryId = $lottery->id ?? null;
        if ($lotteryId) {
            $scrutinyQuery = DB::table('administration_lottery_scrutinies')
                ->where('lottery_id', $lotteryId)
                ->where('is_scrutinized', true)
                ->where('is_saved', true);
            if ($administrationId) {
                $scrutinyQuery->where('administration_id', $administrationId);
            }
            if ($scrutinyQuery->exists()) {
                return 'completed';
            }
        }

        // Día del sorteo o posterior sin escrutinio confirmado por la administración.
        return 'pending_results';
    }

    public function drawStatusLabel(string $drawStatus): string
    {
        return match ($drawStatus) {
            'completed' => 'Sorteado',
            'pending_results' => 'Pendiente de escrutinio',
            default => 'Pendiente de sorteo',
        };
    }

    protected function formatAmountLabel(float $totalPlayed, float $donation, float $total): string
    {
        $fmt = static function (float $n): string {
            if (abs($n - round($n)) < 0.001) {
                return (string) (int) round($n);
            }

            return number_format($n, 2, ',', '.');
        };

        if ($total > 0) {
            return $fmt($total).'€';
        }

        return $fmt($totalPlayed).'€';
    }

    /**
     * Desglose: con varios números → "Jugado 2€ + 2€ + donativo 1€";
     * con uno → "Jugado 4€ + donativo 1€".
     */
    protected function formatAmountBreakdown(float $playedPerNumber, float $donation, int $numberCount): ?string
    {
        $fmt = static function (float $n): string {
            if (abs($n - round($n)) < 0.001) {
                return (string) (int) round($n);
            }

            return number_format($n, 2, ',', '.');
        };

        if ($playedPerNumber <= 0 && $donation <= 0) {
            return null;
        }

        if ($numberCount > 1 && $playedPerNumber > 0) {
            $parts = array_fill(0, $numberCount, $fmt($playedPerNumber).'€');
            $text = 'Jugado '.implode(' + ', $parts);
            if ($donation > 0) {
                $text .= ' + donativo '.$fmt($donation).'€';
            }

            return $text;
        }

        if ($donation > 0 && $playedPerNumber > 0) {
            return 'Jugado '.$fmt($playedPerNumber).'€ + donativo '.$fmt($donation).'€';
        }

        if ($playedPerNumber > 0) {
            return 'Jugado '.$fmt($playedPerNumber).'€';
        }

        if ($donation > 0) {
            return 'Donativo '.$fmt($donation).'€';
        }

        return null;
    }

    /**
     * Diseño asociado al set (preferir aprobado / con snapshot).
     */
    public function resolveDesignForSet(Set $set): ?DesignFormat
    {
        $query = DesignFormat::query()->where('set_id', $set->id);

        $approved = (clone $query)
            ->where('approval_status', 'approved')
            ->orderByDesc('id')
            ->first();
        if ($approved) {
            return $approved;
        }

        $withSnapshot = (clone $query)
            ->whereNotNull('snapshot_path')
            ->where('snapshot_path', '!=', '')
            ->orderByDesc('id')
            ->first();
        if ($withSnapshot) {
            return $withSnapshot;
        }

        return $query->orderByDesc('id')->first();
    }

    public function resolveSnapshotAbsolutePath(?DesignFormat $design): ?string
    {
        if (! $design || empty($design->snapshot_path)) {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', (string) $design->snapshot_path), '/');
        $candidates = [
            storage_path('app/public/'.$relative),
            storage_path('app/'.$relative),
            public_path('storage/'.$relative),
        ];
        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        if (Storage::disk('public')->exists($relative)) {
            return Storage::disk('public')->path($relative);
        }

        return null;
    }
}
