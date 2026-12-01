<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To a client: the team answered their comment. */
class CommentReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $replier,
        public string $creative,
        public string $roundName,
        public string $previewName,
        public string $original,
        public string $reply,
        public string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Reply to your comment on {$this->previewName}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.comment-reply', text: 'mail.comment-reply-text');
    }
}
