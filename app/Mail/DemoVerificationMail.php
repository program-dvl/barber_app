<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DemoVerificationMail extends Mailable
{
    public function __construct(public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your ClipperDesk demo verification code');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.demo-verification');
    }
}
