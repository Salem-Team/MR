<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\User;
use App\Services\Security\Adaptive\RiskAssessment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SecurityAdaptiveRiskMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public RiskAssessment $assessment,
        public string $context,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '['.branding()->displayName().'] [Security] تنبيه مخاطر — '.$this->context,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: '<p>مستخدم: '.e($this->user->email).'</p>'
                .'<p>المستوى: '.e($this->assessment->band->value).' — النقاط: '.(int) $this->assessment->score.'</p>'
                .'<pre style="white-space:pre-wrap">'.e(json_encode($this->assessment->signals, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)).'</pre>',
        );
    }
}
