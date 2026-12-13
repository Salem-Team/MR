<?php

namespace App\Mail;

use App\Models\Contract;
use App\Models\Finance\PriceQuote;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** عرض السعر والعقد معاً للعميل (PDF مرفقان). */
class ClientOfferMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public PriceQuote $quote,
        public Contract $contract,
        private string $quotePdf,
        private string $contractPdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.branding()->displayName().'] عرض السعر والعقد');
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
            Attachment::fromData(fn () => $this->contractPdf, branding()->exportFilename('contract_'.$this->contract->contract_number, 'pdf'))
                ->withMime('application/pdf'),
        ];
    }
}
