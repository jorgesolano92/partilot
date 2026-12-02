<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EconomicPaymentDeadlineReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public array $context,
        public string $recipientType = 'entity',
    ) {}

    public function envelope(): Envelope
    {
        $days = (int) ($this->context['days_before'] ?? 0);
        $lotteryName = (string) ($this->context['lottery_name'] ?? 'Sorteo');
        $entityName = (string) ($this->context['entity_name'] ?? 'Entidad');

        if ($days === 0) {
            $subject = "DECISIÓN REQUERIDA: Fecha límite pago lotería — {$entityName} ({$lotteryName})";
        } elseif ($this->recipientType === 'administration') {
            $subject = "Recordatorio cobro lotería a entidad ({$days}d) — {$entityName} ({$lotteryName})";
        } else {
            $subject = "URGENTE: Fecha límite pago lotería ({$days}d) — {$lotteryName}";
        }

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.economic-payment-deadline-reminder',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
