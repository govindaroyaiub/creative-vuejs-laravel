<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the team: a client approved, withdrew, or reported an issue. */
class RoundDecisionMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param 'good'|'warn'|'bad' $tone  approved / withdrawn / issue: the colour of the status line */
    public function __construct(
        public string $title,
        public string $line,
        public ?string $note,
        public string $link,
        public string $tone = 'good',
        /** Short inbox subject, e.g. "Round 2 · Summer Sale"; the full sentence is in the email. */
        public ?string $about = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title.': '.($this->about ?? $this->line));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.round-decision', text: 'mail.round-decision-text');
    }
}
