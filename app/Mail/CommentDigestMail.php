<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The team's digest of a client's new comments on one round. */
class CommentDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<int, array{author: string, creative: string, body: string, reply: bool}> $items */
    public function __construct(
        public string $previewName,
        public string $roundName,
        public string $projectName,
        public array $items,
        public string $link,
    ) {}

    public function envelope(): Envelope
    {
        $n = count($this->items);

        return new Envelope(subject: "{$n} new comment".($n === 1 ? '' : 's')." on {$this->previewName} · {$this->roundName}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.comment-digest', text: 'mail.comment-digest-text');
    }
}
