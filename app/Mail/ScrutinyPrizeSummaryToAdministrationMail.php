<?php

namespace App\Mail;

use App\Models\Administration;
use App\Models\AdministrationLotteryScrutiny;
use App\Models\Lottery;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScrutinyPrizeSummaryToAdministrationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<int, array<string, mixed>> $entitySummaries
     */
    public function __construct(
        public AdministrationLotteryScrutiny $scrutiny,
        public Administration $administration,
        public Lottery $lottery,
        public string $recipientName,
        public array $entitySummaries,
        public float $grandTotalPrize,
        public string $panelUrl = ''
    ) {}

    public function envelope(): Envelope
    {
        $lotteryName = $this->lottery->name ?? 'Sorteo';

        return new Envelope(
            subject: "Liquidación de premios tras escrutinio · {$lotteryName} - PARTILOT",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.scrutiny-prize-summary-to-administration',
        );
    }
}
