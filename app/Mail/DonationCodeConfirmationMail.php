<?php

namespace App\Mail;

use App\Models\ParticipationDonation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DonationCodeConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ParticipationDonation $donation)
    {
        $this->donation->loadMissing([
            'user',
            'entity.administration',
            'targetAdministration',
            'items.participation.set.reserve.lottery',
        ]);
    }

    public function envelope(): Envelope
    {
        $donAmt = (float) ($this->donation->importe_donacion ?? 0);
        $codAmt = (float) ($this->donation->importe_codigo ?? 0);
        if ($donAmt > 0 && $codAmt > 0) {
            $prefix = 'D-#' . $this->donation->id;
            $label = 'Justificante de donación y código de recarga';
        } elseif ($codAmt > 0) {
            $prefix = 'C-#' . $this->donation->id;
            $label = 'Justificante de código de recarga';
        } else {
            $prefix = 'D-#' . $this->donation->id;
            $label = 'Justificante de donación de premio';
        }

        return new Envelope(subject: "{$label} ({$prefix}) - Partilot");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.donation-code-confirmation');
    }
}

