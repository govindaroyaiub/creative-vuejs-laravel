<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The 6-digit code a guest types to comment or approve in the viewer. */
class GuestCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name, public string $code, public ?string $previewName = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your code: {$this->code}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.guest-code', text: 'mail.guest-code-text');
    }
}
