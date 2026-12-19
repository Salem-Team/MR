<?php

namespace App\Mail;

use App\Models\Finance\PriceQuote;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** عرض السعر للعميل (PDF مرفق). */
class ClientOfferMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public PriceQuote $quote,
        private string $quotePdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.branding()->displayName().'] عرض السعر');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.client-offer');
    }

    /** @return array<int, \Illuminate\Mail\Mailables\Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->quotePdf, branding()->exportFilename('price_quote_'.$this->quote->quote_number, 'pdf'))
                ->withMime('application/pdf'),
        ];
    }
}
