<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ParticipationAnnulledNonPaymentMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public array $context,
    ) {}

    public function envelope(): Envelope
    {
        $lotteryName = (string) ($this->context['lottery_name'] ?? 'Sorteo');
        $entityName = (string) ($this->context['entity_name'] ?? 'Entidad');

        return new Envelope(
            subject: "AVISO IMPORTANTE: Participaciones anuladas por impago — {$entityName} ({$lotteryName})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.participation-annulled-non-payment',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
