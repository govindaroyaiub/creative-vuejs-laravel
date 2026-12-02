<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\newBanner;
use App\Models\newFeedback;
use App\Models\newFeedbackSet;
use App\Models\newGif;
use App\Models\newPreview;
use App\Models\newSocial;
use App\Models\newVersion;
use App\Models\newVideo;
use App\Services\GuestAuth;
use App\Services\ReviewNotifier;
use App\Services\RoundLifecycle;
use App\Support\PreviewTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * What clients do in the viewer (Review), and the team's side of comments.
 *
 * Reading follows the preview's own rule (public, or `requires_login`).
 * Writing needs an identity: a logged-in user or a verified guest
 * (App\Services\GuestAuth). Resolving comments is for the team only
 * (App\Support\PreviewTeam).
 */
class ReviewController extends Controller
{
    private const ASSET_MODELS = [
        'banner' => newBanner::class,
        'video' => newVideo::class,
        'social' => newSocial::class,
        'gif' => newGif::class,
    ];

    public function __construct(private GuestAuth $guests, private RoundLifecycle $lifecycle, private ReviewNotifier $notifier) {}

    /** Every comment on the preview, all rounds (the viewer threads them across rounds). */
    public function index(Request $request, int $previewId)
    {
        $preview = $this->visible($previewId);

        $comments = Comment::with(['user:id,name,client_id', 'guest', 'resolver:id,name'])
            ->where('preview_id', $preview->id)
            ->when($request->integer('round'), fn ($q, $round) => $q->where('feedback_id', $round))
            ->orderBy('id')
            ->get();

        return response()->json($comments->map(fn ($c) => $this->present($c, $preview))->values());
    }

    public function store(Request $request, int $previewId)
    {
        $preview = $this->visible($previewId);
        [$user, $guest] = $this->actor($request);

        $data = $request->validate([
            'feedback_id' => 'required|integer',
            'asset_type' => 'required|in:'.implode(',', Comment::ASSET_TYPES),
            'asset_id' => 'required|integer',
            'parent_id' => 'nullable|integer',
            'body' => 'required|string|max:5000',
            'timecode' => 'nullable|numeric|min:0|max:86400',
        ]);

        $key = 'comment:'.($user ? 'u'.$user->id : 'g'.$guest->id);
        if (RateLimiter::tooManyAttempts($key, 30)) {
            return response()->json(['message' => 'Slow down a little, then try again.'], 429);
        }
        RateLimiter::hit($key, 60);

        if (! empty($data['parent_id'])) {
            // A reply joins its thread, wherever (whichever round) the thread is.
            $parent = Comment::where('preview_id', $preview->id)->whereNull('parent_id')->findOrFail($data['parent_id']);
            $data['feedback_id'] = $parent->feedback_id;
            $data['asset_type'] = $parent->asset_type;
            $data['asset_id'] = $parent->asset_id;
            $data['timecode'] = null;
        } else {
            $this->assertCreativeOfRound($preview, (int) $data['feedback_id'], $data['asset_type'], (int) $data['asset_id']);
            $data['parent_id'] = null;
        }

        $comment = Comment::create($data + [
            'preview_id' => $preview->id,
            'user_id' => $user?->id,
            'guest_id' => $guest?->id,
        ]);

        $this->notifier->commentCreated($comment);

        return response()->json($this->present($comment->load(['user', 'guest']), $preview), 201);
    }

    public function resolve(int $id)
    {
        return $this->setResolved($id, true);
    }

    public function reopen(int $id)
    {
        return $this->setResolved($id, false);
    }

    // ---- Round, client side ------------------------------------------------

    /** The round as the client sees it: approval, delivery, open comments. */
    public function round(Request $request, int $id)
    {
        $round = newFeedback::with(['category', 'approver', 'approverGuest'])->findOrFail($id);
        $this->visible($round->category->preview_id);

        return response()->json($this->roundState($request, $round));
    }

    public function approve(Request $request, int $id)
    {
        return $this->roundAction($request, $id, ['note' => 'nullable|string|max:1000'],
            fn ($round, $user, $guest, $note) => $this->lifecycle->approve($round, $user?->id, $guest?->id, $note), 'approved');
    }

    public function withdraw(Request $request, int $id)
    {
        return $this->roundAction($request, $id, ['note' => 'required|string|max:1000'],
            fn ($round, $user, $guest, $note) => $this->lifecycle->withdrawApproval($round, $user?->id, $note, $guest?->id), 'withdrawn');
    }

    public function reportIssue(Request $request, int $id)
    {
        return $this->roundAction($request, $id, ['note' => 'required|string|max:2000'],
            fn ($round, $user, $guest, $note) => $this->lifecycle->reportIssue($round, $user?->id, $guest?->id, $note), 'issue_reported');
    }

    // ---- Helpers -------------------------------------------------------------

    private function roundAction(Request $request, int $id, array $rules, callable $change, string $event)
    {
        $round = newFeedback::with('category')->findOrFail($id);
        $this->visible($round->category->preview_id);
        [$user, $guest] = $this->actor($request);
        $data = $request->validate($rules, ['note.required' => 'Please add a short reason.']);

        try {
            $note = isset($data['note']) ? (trim($data['note']) ?: null) : null;
            $change($round, $user, $guest, $note);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->notifier->roundDecision($round, $event, $guest?->label ?? $user->label, $note, $user?->id, $guest?->id);

        return response()->json($this->roundState($request, $round->fresh(['category', 'approver', 'approverGuest'])));
    }

    private function roundState(Request $request, newFeedback $round): array
    {
        $guest = $this->guests->current($request);
        $mine = ($round->approved_by_guest && $guest && $round->approved_by_guest === $guest->id)
            || ($round->approved_by && Auth::id() === $round->approved_by);

        return [
            'id' => $round->id,
            'name' => $round->name,
            'is_approved' => (bool) $round->is_approved,
            'approved_at' => $round->approved_at?->toIso8601String(),
            'approved_by' => $round->approvedByName(),
            'approved_by_me' => $mine,
            'is_delivered' => (bool) $round->is_delivered,
            'open_comments' => Comment::where('feedback_id', $round->id)->whereNull('parent_id')->whereNull('resolved_at')->count(),
        ];
    }

    private function setResolved(int $id, bool $resolved)
    {
        $comment = Comment::whereNull('parent_id')->findOrFail($id);
        $preview = newPreview::findOrFail($comment->preview_id);
        abort_unless(PreviewTeam::has(Auth::user(), $preview), 403, 'Only the team can resolve comments.');

        $comment->update($resolved ? ['resolved_at' => now(), 'resolved_by' => Auth::id()] : ['resolved_at' => null, 'resolved_by' => null]);

        return response()->json($this->present($comment->load(['user', 'guest', 'resolver']), $preview));
    }

    /** The preview, if this viewer may see it (same rule as the viewer pages). */
    private function visible(int $previewId): newPreview
    {
        $preview = newPreview::findOrFail($previewId);
        abort_if($preview->requires_login && ! Auth::check(), 403, 'This preview requires you to be logged in.');
        abort_unless($preview->canBeViewedBy(Auth::user()), 403, "You don't have access to this preview.");

        return $preview;
    }

    /** @return array{0: ?\App\Models\User, 1: ?\App\Models\Guest} */
    private function actor(Request $request): array
    {
        if ($user = Auth::user()) {
            return [$user, null];
        }
        if ($guest = $this->guests->current($request)) {
            return [null, $guest];
        }
        abort(401, 'Please tell us who you are first.');
    }

    /** The creative must be in that round, and the round in this preview. */
    private function assertCreativeOfRound(newPreview $preview, int $roundId, string $type, int $assetId): void
    {
        $round = newFeedback::with('category')->find($roundId);
        $asset = self::ASSET_MODELS[$type]::find($assetId);
        $version = $asset ? newVersion::find($asset->version_id) : null;
        $set = $version ? newFeedbackSet::find($version->feedback_set_id) : null;

        abort_unless(
            $round && $round->category?->preview_id === $preview->id && $set && $set->feedback_id === $round->id,
            422,
            'That creative is not part of this round.',
        );
    }

    private function present(Comment $c, newPreview $preview): array
    {
        $team = $c->user && PreviewTeam::has($c->user, $preview);

        return [
            'id' => $c->id,
            'feedback_id' => $c->feedback_id,
            'asset_type' => $c->asset_type,
            'asset_id' => $c->asset_id,
            'parent_id' => $c->parent_id,
            'body' => $c->body,
            'timecode' => $c->timecode,
            'created_at' => $c->created_at?->toIso8601String(),
            'author' => ['name' => $c->authorName(), 'kind' => $team ? 'team' : 'client', 'guest' => (bool) $c->guest_id],
            'resolved' => $c->resolved_at ? ['by' => $c->resolver?->name ?? 'Team', 'at' => $c->resolved_at->toIso8601String()] : null,
        ];
    }
}
