<?php

namespace App\Mail;

use App\Models\Entity;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\Lottery;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EntityPrizeFundsConfirmedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Entity $entity,
        public Lottery $lottery,
        public EntityLotteryPrizeSetting $setting,
        public string $recipientName,
        public float $confirmedAmount,
        public bool $paymentsActivated,
        public string $depositConcept,
        public string $panelUrl = ''
    ) {}

    public function envelope(): Envelope
    {
        $lotteryName = $this->lottery->name ?? 'Sorteo';
        $entityName = $this->entity->name ?? 'Entidad';
        $prefix = $this->paymentsActivated
            ? 'Ingreso confirmado y pago de premios activado'
            : 'Ingreso de fondos confirmado';

        return new Envelope(
            subject: "{$prefix} · {$entityName} ({$lotteryName}) - PARTILOT",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.entity-prize-funds-confirmed',
        );
    }
}
