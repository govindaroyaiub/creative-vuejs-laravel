<?php

namespace App\Jobs;

use App\Mail\CommentDigestMail;
use App\Models\Comment;
use App\Models\newFeedback;
use App\Models\newPreview;
use App\Services\ReviewNotifier;
use App\Support\PreviewTeam;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * One email per round with the client's new comments, sent once the client
 * has gone quiet for ReviewNotifier::DIGEST_MINUTES. Every comment queues one
 * of these; all but the last find a newer comment and stop.
 */
class SendCommentDigest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $roundId) {}

    public function handle(ReviewNotifier $notifier): void
    {
        $round = newFeedback::with('category')->find($this->roundId);
        $preview = $round ? newPreview::find($round->category->preview_id) : null;
        if (! $round || ! $preview) {
            return;
        }

        $quietSince = now()->subMinutes(ReviewNotifier::DIGEST_MINUTES)->addSeconds(5);
        $clientComments = Comment::with(['user', 'guest'])
            ->where('feedback_id', $round->id)
            ->get()
            ->reject(fn ($c) => $c->user && PreviewTeam::has($c->user, $preview));

        // Someone is still typing: a later job sends the digest.
        if ($clientComments->contains(fn ($c) => $c->created_at->gt($quietSince))) {
            return;
        }

        $key = "comment-digest:{$round->id}";
        $lastSent = Cache::get($key);
        $new = $clientComments->filter(fn ($c) => ! $lastSent || $c->id > $lastSent)->sortBy('id')->values();
        if ($new->isEmpty()) {
            return;
        }

        $items = $new->map(fn ($c) => [
            'author' => $c->authorName(),
            'creative' => ReviewNotifier::creativeLabel($c),
            'body' => $c->body,
            'reply' => (bool) $c->parent_id,
        ])->all();

        foreach ($notifier->teamEmails($preview) as $email) {
            Mail::to($email)->send(new CommentDigestMail($preview->name, $round->name, $round->category->name, $items, url($notifier->updateLink($preview, $round))));
        }

        Cache::forever($key, $new->last()->id);
    }
}
