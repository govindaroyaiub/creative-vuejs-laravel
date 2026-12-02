<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Jobs\SendCommentDigest;
use App\Mail\CommentReplyMail;
use App\Mail\RoundDecisionMail;
use App\Models\Comment;
use App\Models\Notification;
use App\Models\User;
use App\Models\newFeedback;
use App\Models\newPreview;
use App\Support\PreviewTeam;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Tells people about what clients do in the viewer.
 *
 *  - Client comment: a bell item for the team (one per person per round per
 *    10 minutes, counting up), and an email digest of the round ~10 minutes
 *    after the last comment (SendCommentDigest).
 *  - Team comment: a bell item for the rest of the team (no email); a reply
 *    to a client's thread is also emailed to that client.
 *  - Client approves / withdraws / reports an issue: a bell item and an email
 *    to the team, right away.
 *
 * "The team" for email is the preview's uploader and team members; the bell
 * goes to everyone who can see the preview (NotificationService).
 */
class ReviewNotifier
{
    public const DIGEST_MINUTES = 10;

    public function commentCreated(Comment $comment): void
    {
        $comment->loadMissing(['user', 'guest', 'round.category', 'parent']);
        $preview = newPreview::find($comment->preview_id);
        if (! $preview) {
            return;
        }

        $fromTeam = $comment->user && PreviewTeam::has($comment->user, $preview);

        if ($fromTeam) {
            // The rest of the team hears about it (bell only, no email)...
            $this->bellForComment($comment, $preview, teamOnly: true);
            // ...and a reply to a client's thread is emailed to that client.
            if ($comment->parent_id) {
                $this->emailReply($comment, $preview);
            }

            return;
        }

        $this->bellForComment($comment, $preview);

        // Each comment pushes the digest back; the job sends only once things go quiet.
        SendCommentDigest::dispatch($comment->feedback_id)->delay(now()->addMinutes(self::DIGEST_MINUTES));
    }

    /** approved | withdrawn | issue_reported */
    public function roundDecision(newFeedback $round, string $type, string $actor, ?string $note, ?int $userId, ?int $guestId): void
    {
        $round->loadMissing('category');
        $preview = newPreview::find($round->category->preview_id);
        if (! $preview) {
            return;
        }

        [$title, $verb] = match ($type) {
            'approved' => ['Round approved', 'approved'],
            'withdrawn' => ['Approval withdrawn', 'withdrew the approval of'],
            default => ['Issue reported', 'reported an issue with'],
        };
        $where = "{$round->name} of {$round->category->name}";

        NotificationService::notifyPreviewUsers(
            $preview->id,
            'round_'.$type,
            $title,
            "{$actor} {$verb} {$where}".($note ? ': “'.Str::limit($note, 120).'”' : ''),
            $this->updateLink($preview, $round),
            ['feedback_id' => $round->id, 'preview_name' => $preview->name, 'note' => $note],
            $userId,
            $guestId,
        );

        foreach ($this->teamEmails($preview, $userId) as $email) {
            $tone = ['approved' => 'good', 'withdrawn' => 'warn'][$type] ?? 'bad';
            Mail::to($email)->queue(new RoundDecisionMail($title, "{$actor} {$verb} {$where} ({$preview->name}).", $note, url($this->updateLink($preview, $round)), $tone, "{$round->name} · {$preview->name}"));
        }
    }

    /**
     * A teammate changed a round's state in the Update page (an approval given
     * by email/phone, or taken back). Bell only: the rest of the team should
     * know the round is (no longer) ready to deliver; no email for this.
     *
     * @param 'marked_approved'|'withdrawn' $type
     */
    public function staffDecision(newFeedback $round, string $type, User $by, ?string $note): void
    {
        $round->loadMissing('category');
        $preview = newPreview::find($round->category->preview_id);
        if (! $preview) {
            return;
        }

        $where = "{$round->name} of {$round->category->name}";
        [$notifType, $title, $line] = $type === 'marked_approved'
            ? ['round_approved', 'Marked approved', "{$by->name} marked {$where} approved"]
            : ['round_withdrawn', 'Approval withdrawn', "{$by->name} withdrew the approval of {$where}"];

        NotificationService::notifyPreviewUsers(
            $preview->id,
            $notifType,
            $title,
            $line.($note ? ': “'.Str::limit($note, 120).'”' : ''),
            $this->updateLink($preview, $round),
            ['feedback_id' => $round->id, 'preview_name' => $preview->name, 'note' => $note, 'by_staff' => true],
            $by->id,
        );
    }

    /** Where the team answers: the Update page, on that round, with the creative selected. */
    public function updateLink(newPreview $preview, newFeedback $round, ?Comment $comment = null): string
    {
        $q = ['project' => $round->category_id, 'round' => $round->id];
        if ($comment) {
            $q['asset'] = "{$comment->asset_type}:{$comment->asset_id}";
        }

        return '/previews/update/'.$preview->id.'?'.http_build_query($q);
    }

    /** Emails of the people working on the preview: uploader + team members. */
    public function teamEmails(newPreview $preview, ?int $exceptUserId = null): array
    {
        $ids = array_map('intval', (array) ($preview->team_members ?? []));
        if ($preview->uploader_id) {
            $ids[] = (int) $preview->uploader_id;
        }

        return User::whereIn('id', array_unique($ids))
            ->when($exceptUserId, fn ($q) => $q->whereKeyNot($exceptUserId))
            ->whereNotNull('email')
            ->pluck('email')
            ->unique()
            ->values()
            ->all();
    }

    /** "300x250", or the creative's name, for messages. */
    public static function creativeLabel(Comment $comment): string
    {
        $model = [
            'banner' => \App\Models\newBanner::class, 'video' => \App\Models\newVideo::class,
            'social' => \App\Models\newSocial::class, 'gif' => \App\Models\newGif::class,
        ][$comment->asset_type] ?? null;
        $asset = $model ? $model::with('size')->find($comment->asset_id) : null;
        $size = $asset?->size;

        return $size?->width ? "{$size->width}x{$size->height}" : ($asset?->name ?: ucfirst($comment->asset_type));
    }

    /** @param bool $teamOnly  a team member's comment: tell only the rest of the team */
    private function bellForComment(Comment $comment, newPreview $preview, bool $teamOnly = false): void
    {
        $round = $comment->round;
        $author = $comment->authorName();
        $authorKey = $comment->guest_id ? 'g'.$comment->guest_id : 'u'.$comment->user_id;
        $label = self::creativeLabel($comment);
        $link = $this->updateLink($preview, $round, $comment);
        $since = now()->subMinutes(self::DIGEST_MINUTES);

        foreach (NotificationService::previewRecipients($preview->id, $comment->user_id) as $user) {
            if ($teamOnly && ! PreviewTeam::has($user, $preview)) {
                continue;
            }
            // Still unread from the same person on the same round: count up instead of piling up.
            $open = Notification::where('user_id', $user->id)
                ->where('type', 'comment_created')
                ->where('is_read', false)
                ->where('created_at', '>=', $since)
                ->where('data->feedback_id', $round->id)
                ->where('data->author_key', $authorKey)
                ->latest('id')
                ->first();

            if ($open) {
                $count = (int) ($open->data['count'] ?? 1) + 1;
                $open->update([
                    'message' => "{$author} left {$count} comments on {$round->name}",
                    'data' => array_merge($open->data, ['count' => $count]),
                ]);
                continue;
            }

            $notification = Notification::create([
                'user_id' => $user->id,
                'type' => 'comment_created',
                'title' => 'New comment',
                'message' => "{$author} commented on {$label} · {$round->name}: “".Str::limit($comment->body, 100).'”',
                'data' => ['feedback_id' => $round->id, 'author_key' => $authorKey, 'count' => 1, 'preview_name' => $preview->name],
                'link' => $link,
                'preview_id' => $preview->id,
                'actor_id' => $comment->user_id,
                'guest_id' => $comment->guest_id,
                'is_read' => false,
            ]);
            broadcast(new NotificationCreated($notification))->toOthers();
        }
    }

    private function emailReply(Comment $reply, newPreview $preview): void
    {
        $root = $reply->parent;
        $to = $root?->guest?->email ?? (($root?->user && ! PreviewTeam::has($root->user, $preview)) ? $root->user->email : null);
        if (! $to) {
            return;
        }

        $round = $reply->round;
        $link = url('/previews/review/'.$preview->slug.'?'.http_build_query(['project' => $round->category_id, 'round' => $round->id]));
        Mail::to($to)->queue(new CommentReplyMail(
            $reply->authorName(),
            self::creativeLabel($root),
            $round->name,
            $preview->name,
            $root->body,
            $reply->body,
            $link,
            self::thread($root, $reply),
        ));
    }

    /**
     * The conversation for the reply email: the client's comment and the
     * replies up to this one (the last few only), oldest first. "mine" marks
     * messages written by the person the email goes to.
     */
    private static function thread(Comment $root, Comment $upTo, int $max = 8): array
    {
        $replies = $root->replies()->with(['user', 'guest'])
            ->where('id', '<=', $upTo->id)
            ->orderBy('id')
            ->get();

        $mine = fn (Comment $c) => $root->guest_id ? $c->guest_id === $root->guest_id : ($c->user_id && $c->user_id === $root->user_id);

        return collect([$root])->concat($replies)
            ->slice(-$max)
            ->map(fn (Comment $c) => [
                'author' => $c->authorName(),
                'initials' => self::initials($c->authorName()),
                'body' => $c->body,
                'mine' => $mine($c),
                'at' => $c->created_at?->format('j M, H:i'),
            ])
            ->values()
            ->all();
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $name))) ?: [];
        $letters = collect($words)->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');

        return $letters ?: '?';
    }
}
