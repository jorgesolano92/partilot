<?php

namespace App\Mail;

use App\Models\ParticipationCollection;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TransferCollectionConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ParticipationCollection $collection)
    {
        $this->collection->loadMissing([
            'user',
            'items.entity',
            'items.participation.set.reserve.lottery',
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Justificante de cobro por transferencia (T-#' . $this->collection->id . ') - Partilot'
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.transfer-collection-confirmation');
    }
}

