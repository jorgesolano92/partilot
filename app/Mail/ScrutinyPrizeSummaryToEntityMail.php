<?php

namespace App\Mail;

use App\Models\Administration;
use App\Models\AdministrationLotteryScrutiny;
use App\Models\Entity;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\Lottery;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScrutinyPrizeSummaryToEntityMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<string, mixed> $breakdown
     * @param array<string, string> $partilotBank
     * @param array<string, mixed> $presencialContact
     */
    public function __construct(
        public AdministrationLotteryScrutiny $scrutiny,
        public Entity $entity,
        public ?Administration $administration,
        public Lottery $lottery,
        public EntityLotteryPrizeSetting $setting,
        public string $recipientName,
        public string $scenarioCode,
        public array $breakdown,
        public array $partilotBank,
        public string $depositConcept,
        public array $presencialContact = [],
        public string $panelUrl = ''
    ) {}

    public function envelope(): Envelope
    {
        $lotteryName = $this->lottery->name ?? 'Sorteo';
        $entityName = $this->entity->name ?? 'Entidad';

        return new Envelope(
            subject: "Resultado de escrutinio y gestión de premios · {$entityName} ({$lotteryName}) - PARTILOT",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.scrutiny-prize-summary-to-entity',
        );
    }
}
