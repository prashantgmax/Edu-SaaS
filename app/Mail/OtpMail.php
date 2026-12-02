<?php

namespace App\Mail;

use App\Enums\OtpPurpose;
use App\Support\Organization;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * OTP email (fallback channel, C-01). Deliberately NOT queued: the code must
 * never be written into a queue payload. The code is in the body only.
 */
class OtpMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly OtpPurpose $purpose,
        public readonly int $ttlMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('otp.mail.subject', ['organization' => Organization::name($this->locale)]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.otp',
            with: [
                'code' => $this->code,
                'purposeText' => __('otp.purpose.'.$this->purpose->value),
                'minutes' => $this->ttlMinutes,
                'organization' => Organization::name($this->locale),
            ],
        );
    }
}
