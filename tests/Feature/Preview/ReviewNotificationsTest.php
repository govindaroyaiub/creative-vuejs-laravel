<?php

declare(strict_types=1);

use App\Jobs\SendCommentDigest;
use App\Mail\CommentDigestMail;
use App\Mail\CommentReplyMail;
use App\Mail\RoundDecisionMail;
use App\Models\Comment;
use App\Models\Notification;
use App\Services\GuestAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Helpers/review.php';

beforeEach(function () {
    Event::fake();
    Mail::fake();
});

function asGuest(object $t, string $cookie)
{
    return $t->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie);
}

it('rings the team bell for a client comment, and counts up instead of piling up', function () {
    Bus::fake([SendCommentDigest::class]);
    $t = reviewTree();
    $staff = staffUser();
    [$guest, $cookie] = verifiedGuest();

    asGuest($this, $cookie)->postJson("/previews/{$t['preview']->id}/comments", commentOn($t))->assertCreated();
    asGuest($this, $cookie)->postJson("/previews/{$t['preview']->id}/comments", commentOn($t, ['body' => 'And the CTA']))->assertCreated();

    $bell = Notification::where('user_id', $staff->id)->where('type', 'comment_created')->get();
    expect($bell)->toHaveCount(1)
        ->and($bell[0]->message)->toBe('Sarah (talpa.nl) left 2 comments on Round 1')
        ->and($bell[0]->guest_id)->toBe($guest->id)
        ->and($bell[0]->link)->toContain("round={$t['round']->id}")
        ->and($bell[0]->link)->toContain('asset=banner%3A'.$t['banner']->id);

    Bus::assertDispatchedTimes(SendCommentDigest::class, 2);
});

it('rings only the rest of the team for a team member\'s comment, without email', function () {
    Bus::fake([SendCommentDigest::class]);
    $t = reviewTree();
    $anna = staffUser();
    $bob = staffUser();
    $client = \App\Models\User::factory()->admin()->create(['client_id' => $t['client']->id]);

    $this->actingAs($anna)->postJson("/previews/{$t['preview']->id}/comments", commentOn($t, ['body' => 'Fixing this now']))->assertCreated();

    expect(Notification::where('user_id', $bob->id)->value('message'))->toBe("{$anna->name} commented on 300x250 · Round 1: “Fixing this now”")
        ->and(Notification::where('user_id', $anna->id)->exists())->toBeFalse()
        ->and(Notification::where('user_id', $client->id)->exists())->toBeFalse();
    Bus::assertNotDispatched(SendCommentDigest::class);
});

it('names a client account with its company', function () {
    Bus::fake([SendCommentDigest::class]);
    $t = reviewTree();
    staffUser();
    $dirk = \App\Models\User::factory()->create(['name' => 'Mark', 'client_id' => \App\Models\Client::factory()->create(['name' => 'Dirk'])->id]);

    $this->actingAs($dirk)->postJson("/previews/{$t['preview']->id}/comments", commentOn($t))
        ->assertCreated()
        ->assertJsonPath('author.name', 'Mark (Dirk)');
});

it('emails one digest once the client goes quiet', function () {
    $t = reviewTree();
    [$guest] = verifiedGuest();
    Comment::create(commentOn($t) + ['preview_id' => $t['preview']->id, 'guest_id' => $guest->id]);

    // still within the quiet window: nothing yet
    (new SendCommentDigest($t['round']->id))->handle(app(\App\Services\ReviewNotifier::class));
    Mail::assertNothingSent();

    $this->travel(11)->minutes();
    (new SendCommentDigest($t['round']->id))->handle(app(\App\Services\ReviewNotifier::class));
    Mail::assertSent(CommentDigestMail::class, fn ($m) => $m->hasTo($t['preview']->uploader->email) && count($m->items) === 1);

    // the same comments are not sent twice
    (new SendCommentDigest($t['round']->id))->handle(app(\App\Services\ReviewNotifier::class));
    Mail::assertSent(CommentDigestMail::class, 1);
});

it('emails the client when the team replies to their comment', function () {
    $t = reviewTree();
    [$guest] = verifiedGuest();
    $root = Comment::create(commentOn($t) + ['preview_id' => $t['preview']->id, 'guest_id' => $guest->id]);

    $this->actingAs(staffUser())
        ->postJson("/previews/{$t['preview']->id}/comments", commentOn($t, ['parent_id' => $root->id, 'body' => 'Done, logo is bigger']))
        ->assertCreated();

    Mail::assertQueued(CommentReplyMail::class, fn ($m) => $m->hasTo('sarah@talpa.nl') && $m->reply === 'Done, logo is bigger');
});

it('sends the reply email as the whole conversation, oldest first', function () {
    $t = reviewTree();
    [$guest] = verifiedGuest();
    $root = Comment::create(commentOn($t, ['body' => 'Logo bigger?']) + ['preview_id' => $t['preview']->id, 'guest_id' => $guest->id]);
    Comment::create(commentOn($t, ['parent_id' => $root->id, 'body' => 'About 20%']) + ['preview_id' => $t['preview']->id, 'guest_id' => $guest->id]);

    $this->actingAs(staffUser())
        ->postJson("/previews/{$t['preview']->id}/comments", commentOn($t, ['parent_id' => $root->id, 'body' => 'Done']))
        ->assertCreated();

    Mail::assertQueued(CommentReplyMail::class, function ($m) {
        $bodies = array_column($m->thread, 'body');
        $mine = array_column($m->thread, 'mine');

        return $bodies === ['Logo bigger?', 'About 20%', 'Done'] && $mine === [true, true, false]
            && str_contains($m->render(), 'About 20%');
    });
});

it('tells the team right away when the client approves', function () {
    $t = reviewTree();
    $staff = staffUser();
    [, $cookie] = verifiedGuest();

    asGuest($this, $cookie)->postJson("/review/rounds/{$t['round']->id}/approve", ['note' => 'Go'])->assertOk();

    expect(Notification::where('user_id', $staff->id)->where('type', 'round_approved')->value('message'))
        ->toBe('Sarah (talpa.nl) approved Round 1 of Banners: “Go”');
    Mail::assertQueued(RoundDecisionMail::class, fn ($m) => $m->hasTo($t['preview']->uploader->email) && $m->title === 'Round approved');
});

it('tells the rest of the team when a teammate marks a round approved or withdraws it', function () {
    $t = reviewTree();
    $t['round']->update(['is_approved' => false]);
    $anna = staffUser();
    $bob = staffUser();

    $this->actingAs($anna)->postJson(route('previews.round.mark-approved', $t['round']->id), ['note' => 'Approved by email'])->assertOk();
    $this->actingAs($anna)->postJson(route('previews.round.withdraw-approval', $t['round']->id), ['note' => 'Client called back'])->assertOk();

    $bell = Notification::where('user_id', $bob->id)->orderBy('id')->pluck('message')->all();
    expect($bell)->toBe([
        "{$anna->name} marked Round 1 of Banners approved: “Approved by email”",
        "{$anna->name} withdrew the approval of Round 1 of Banners: “Client called back”",
    ])
        ->and(Notification::where('user_id', $anna->id)->count())->toBe(0); // not for your own click
    Mail::assertNothingQueued();
});

it('lists comments and round decisions in the preview history', function () {
    $t = reviewTree();
    $staff = staffUser();
    [$guest, $cookie] = verifiedGuest();
    asGuest($this, $cookie)->postJson("/previews/{$t['preview']->id}/comments", commentOn($t))->assertCreated();
    asGuest($this, $cookie)->postJson("/review/rounds/{$t['round']->id}/approve", ['note' => 'Go'])->assertOk();

    $rows = collect($this->actingAs($staff)->getJson("/previews/{$t['preview']->id}/activity")->assertOk()->json('data'));

    expect($rows->firstWhere('kind', 'comment'))->toMatchArray([
        'actor' => 'Sarah (talpa.nl)', 'round' => 'Round 1', 'creative' => '300x250', 'body' => 'Logo bigger please',
    ])
        ->and($rows->firstWhere('kind', 'round'))->toMatchArray([
            'event' => 'approved', 'actor' => 'Sarah (talpa.nl)', 'round' => 'Round 1', 'note' => 'Go',
        ]);
});
