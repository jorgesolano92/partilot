<?php

namespace App\Mail;

use App\Models\Lottery;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LotteryResultsMissingAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Lottery $lottery,
        public string $panelUrl = '',
        public string $reason = 'Han pasado más de 24 horas desde la celebración del sorteo sin obtener resultados desde SELAE.'
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "AVISO RESULTADOS (>24h): No se han podido obtener los resultados de {$this->lottery->name}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.lottery-results-missing-alert',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
