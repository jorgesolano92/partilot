<?php

namespace App\Mail;

use App\Models\ParticipationAssignmentProposal;
use App\Models\Seller;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ParticipationAssignmentRejectedEntityMail extends Mailable
{
    use Queueable, SerializesModels;

    public Seller $seller;

    public ParticipationAssignmentProposal $proposal;

    public function __construct(Seller $seller, ParticipationAssignmentProposal $proposal)
    {
        $this->seller = $seller;
        $this->proposal = $proposal;
    }

    public function envelope(): Envelope
    {
        $lotteryName = $this->proposal->lottery?->name ?? 'sorteo';

        return new Envelope(
            subject: 'Vendedor ha rechazado asignación — '.$lotteryName,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.participation-assignment-rejected-entity',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
