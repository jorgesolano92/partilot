<?php

namespace App\Mail;

use App\Models\Devolution;
use App\Models\DevolutionDetail;
use App\Models\SellerSettlement;
use App\Services\SellerSettlementRegistrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class DevolutionReturnedToEntityManagerMail extends Mailable
{
    use Queueable, SerializesModels;

    public Devolution $devolution;

    public ?\App\Models\User $entityManagerUser;

    /** @var Collection<int, \App\Models\Participation> */
    public Collection $returnedParticipations;

    /** @var Collection<int, \App\Models\Participation> */
    public Collection $soldParticipations;

    public int $returnedCount = 0;

    public float $returnedAmount = 0.0;

    public int $soldCount = 0;

    public float $soldAmount = 0.0;

    public float $paidAmount = 0.0;

    public float $pendingAmount = 0.0;

    public float $liquidationAmount = 0.0;

    public int $fullDecimosCount = 0;

    public float $playedAmount = 0.0;

    public string $devolutionCode = '';

    public string $downloadPdfUrl = '';

    public float $donationAmount = 0.0;

    public float $lotteryAmount = 0.0;

    public int $reserveTotal = 0;

    public int $reserveSold = 0;

    public int $reserveReturned = 0;

    public int $reserveAvailable = 0;

    public int $reserveAnnulled = 0;

    public string $reservationNumbers = '—';

    public function __construct(Devolution $devolution)
    {
        $this->devolution = $devolution->loadMissing([
            'entity',
            'entity.manager.user',
            'entity.administration',
            'lottery',
            'payments',
            'seller',
        ]);

        $this->entityManagerUser = $this->devolution->entity?->manager?->user;

        $details = DevolutionDetail::query()
            ->where('devolution_id', $this->devolution->id)
            ->with('participation.set')
            ->get();

        $this->returnedParticipations = $details
            ->whereIn('action', ['devolver', 'devolver_vendedor'])
            ->pluck('participation')
            ->filter()
            ->values();

        $this->soldParticipations = $details
            ->where('action', 'vender')
            ->pluck('participation')
            ->filter()
            ->values();

        $price = fn ($p) => $p
            ? (float) SellerSettlementRegistrationService::participationPrice($p)
            : 0.0;

        $this->returnedCount = $this->returnedParticipations->count();
        $this->returnedAmount = round((float) $this->returnedParticipations->sum($price), 2);

        $this->soldCount = $this->soldParticipations->count();
        $this->soldAmount = round((float) $this->soldParticipations->sum($price), 2);

        $this->paidAmount = round((float) $this->devolution->payments->sum('amount'), 2);

        $settlement = SellerSettlement::query()
            ->where('notes', 'Pago en devolución #'.$this->devolution->id)
            ->orderByDesc('id')
            ->first();

        if ($settlement) {
            $this->pendingAmount = round(max(0, (float) $settlement->pending_amount), 2);
        } else {
            // Sin apunte de settlement: pendiente ≈ liquidación pedida − pagado en esta operación
            $this->pendingAmount = round(max(0, (float) $this->devolution->total_liquidation - $this->paidAmount), 2);
        }

        $this->liquidationAmount = round((float) ($this->devolution->total_liquidation ?? 0), 2);
        $this->playedAmount = round((float) $this->soldParticipations->sum(function ($p) {
            return (float) ($p?->set?->played_amount ?? 0);
        }), 2);
        if ($this->playedAmount <= 0 && $this->liquidationAmount > 0 && ! $this->devolution->seller_id && $this->devolution->entity_id && $this->devolution->lottery_id) {
            $sets = \App\Models\Set::query()
                ->where('entity_id', $this->devolution->entity_id)
                ->whereHas('reserve', fn ($q) => $q->where('lottery_id', $this->devolution->lottery_id))
                ->get();
            foreach ($sets as $set) {
                $soldInSet = \App\Models\Participation::query()
                    ->where('set_id', $set->id)
                    ->where('status', '!=', 'anulada')
                    ->where('status', '!=', 'devuelta')
                    ->where(function ($q) {
                        $q->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
                          ->orWhere('status', 'vendida');
                    })
                    ->count();
                $this->playedAmount += $soldInSet * (float) ($set->played_amount ?? 0);
            }
            $this->playedAmount = round($this->playedAmount, 2);
        }
        $ticketPrice = (float) ($this->devolution->lottery?->ticket_price ?? 0);
        if ($ticketPrice <= 0) {
            $ticketPrice = 20.0;
        }
        $this->fullDecimosCount = $this->playedAmount > 0 ? (int) ceil($this->playedAmount / $ticketPrice) : 0;
        $this->lotteryAmount = $this->playedAmount > 0.009
            ? round(ceil(($this->playedAmount - 0.0001) / $ticketPrice) * $ticketPrice, 2)
            : 0.0;

        $this->devolutionCode = 'DEV-'.str_pad((string) $this->devolution->id, 4, '0', STR_PAD_LEFT);
        $this->downloadPdfUrl = \Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.devolution', [
            'id' => $this->devolution->id,
        ]);

        $reserveId = $this->devolution->resolvedReserveId();
        $reserveObj = $reserveId ? \App\Models\Reserve::find($reserveId, ['id', 'reservation_numbers']) : null;
        $nums = is_array($reserveObj?->reservation_numbers)
            ? array_values(array_filter($reserveObj->reservation_numbers, fn ($n) => trim((string) $n) !== ''))
            : [];
        $this->reservationNumbers = ! empty($nums) ? implode(' · ', $nums) : '—';

        $setIds = $reserveId
            ? \App\Models\Set::where('reserve_id', $reserveId)->pluck('id')->all()
            : $details->pluck('participation.set_id')->filter()->unique()->values()->all();
        if (! empty($setIds)) {
            $baseQ = \App\Models\Participation::whereIn('set_id', $setIds);
            if ($this->devolution->seller_id) {
                $baseQ->where('seller_id', $this->devolution->seller_id);
            }
            $this->reserveTotal = (clone $baseQ)->count();
            $this->reserveSold = (clone $baseQ)->sold()->count();
            $this->reserveReturned = (clone $baseQ)->where('status', 'devuelta')->count();
            $this->reserveAvailable = (clone $baseQ)->whereIn('status', ['disponible', 'asignada'])->count();
            $this->reserveAnnulled = (clone $baseQ)->where('status', 'anulada')->count();

            $setsList = \App\Models\Set::whereIn('id', $setIds)->get(['id', 'donation_amount']);
            $soldQ = \App\Models\Participation::whereIn('set_id', $setIds)->sold();
            if ($this->devolution->seller_id) {
                $soldQ->where('seller_id', $this->devolution->seller_id);
            }
            $soldBySet = $soldQ->selectRaw('set_id, COUNT(*) as c')->groupBy('set_id')->pluck('c', 'set_id');
            foreach ($setsList as $st) {
                $this->donationAmount += (int) ($soldBySet[$st->id] ?? 0) * round((float) ($st->donation_amount ?? 0), 2);
            }
            $this->donationAmount = round($this->donationAmount, 2);
        }
    }

    public function envelope(): Envelope
    {
        $subject = ($this->returnedCount === 0 && ! $this->devolution->seller_id)
            ? 'Cierre de sorteo (Devolución 0 - Todo vendido) - Partilot'
            : 'Devolución procesada - Partilot';

        return new Envelope(
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.devolution-transmission-to-entity-manager',
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        try {
            $built = app(\App\Services\DevolutionSinglePdfService::class)->build((int) $this->devolution->id);

            return [
                \Illuminate\Mail\Mailables\Attachment::fromData(
                    fn () => $built['binary'],
                    $built['filename']
                )->withMime('application/pdf'),
            ];
        } catch (\Throwable) {
            return [];
        }
    }
}
