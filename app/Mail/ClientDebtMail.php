<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ClientDebtMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $clientName,
        public float $amount,
        public string $dueDate,
        public string $custodyCode,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'إشعار بدين مستحق - '.branding()->displayName(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.client-debt',
        );
    }
}
