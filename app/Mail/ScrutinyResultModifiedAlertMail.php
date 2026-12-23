<?php

namespace App\Mail;

use App\Models\ScrutinyResultAuditLog;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScrutinyResultModifiedAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ScrutinyResultAuditLog $auditLog,
        public string $panelUrl = '',
        public array $fieldChanges = []
    ) {}

    public function envelope(): Envelope
    {
        $lotteryName = $this->auditLog->lottery?->name ?? ('Sorteo #' . $this->auditLog->lottery_id);
        $adminName = $this->auditLog->administration?->name ?? ('Administración #' . $this->auditLog->administration_id);

        return new Envelope(
            subject: "ALERTA ESCRUTINIO: {$adminName} modificó resultados en {$lotteryName}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.scrutiny-result-modified-alert',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
