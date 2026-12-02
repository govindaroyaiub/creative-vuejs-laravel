<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** An account made by staff: "set your password" with the signed invite link (7 days). */
class WelcomeInviteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name, public ?string $invitedBy, public string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Planet Nine account is ready');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.welcome-invite', text: 'mail.welcome-invite-text');
    }
}
