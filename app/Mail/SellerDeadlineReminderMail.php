<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SellerDeadlineReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public array $context,
        public string $recipientType = 'seller',
    ) {}

    public function envelope(): Envelope
    {
        $days = (int) ($this->context['days_before'] ?? 0);
        $setName = (string) ($this->context['set_name'] ?? 'Set');
        $prefix = $days === 0 ? 'ÚLTIMO DÍA devolución vendedor' : "Aviso devolución vendedor ({$days}d)";

        return new Envelope(
            subject: "{$prefix} — {$setName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.seller-deadline-reminder',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
