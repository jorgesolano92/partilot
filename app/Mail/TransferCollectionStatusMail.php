<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TransferCollectionStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public array $context,
        public string $statusType = 'paid',
    ) {}

    public function envelope(): Envelope
    {
        $amount = number_format((float) ($this->context['amount'] ?? 0), 2, ',', '.').' €';
        $subject = $this->statusType === 'reverted'
            ? "Incidencia en tu transferencia de premio ({$amount}) — Participaciones disponibles de nuevo"
            : "Transferencia de premio pagada ({$amount}) — Partilot";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.transfer-collection-status',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
