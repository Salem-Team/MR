<?php

namespace App\Mail;

use App\Models\Contract;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** عقد المقايسة للعميل (PDF مرفق). */
class ClientContractMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Contract $contract,
        private string $contractPdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.branding()->displayName().'] العقد');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.client-contract');
    }

    /** @return array<int, \Illuminate\Mail\Mailables\Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->contractPdf, branding()->exportFilename('boq_contract_'.$this->contract->contract_number, 'pdf'))
                ->withMime('application/pdf'),
        ];
    }
}
