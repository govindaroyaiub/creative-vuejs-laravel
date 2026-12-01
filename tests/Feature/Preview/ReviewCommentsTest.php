<?php

declare(strict_types=1);

use App\Models\BannerSize;
use App\Models\Client;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\User;
use App\Models\newBanner;
use App\Models\newCategory;
use App\Models\newFeedback;
use App\Models\newFeedbackSet;
use App\Models\newPreview;
use App\Models\newVersion;
use App\Services\GuestAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Helpers/review.php';

it('asks who you are before a comment', function () {
    $t = reviewTree();

    $this->postJson("/previews/{$t['preview']->id}/comments", commentOn($t))->assertStatus(401);
    expect(Comment::count())->toBe(0);
});

it('saves a verified guest\'s comment and lists it with their name', function () {
    $t = reviewTree();
    [, $cookie] = verifiedGuest();

    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)
        ->postJson("/previews/{$t['preview']->id}/comments", commentOn($t))
        ->assertCreated()
        ->assertJsonPath('author.name', 'Sarah (talpa.nl)')
        ->assertJsonPath('author.kind', 'client')
        ->assertJsonPath('author.guest', true);

    $this->getJson("/previews/{$t['preview']->id}/comments")
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.body', 'Logo bigger please');
});

it('refuses a creative from another round or preview', function () {
    $t = reviewTree();
    $other = reviewTree();
    [, $cookie] = verifiedGuest();

    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)
        ->postJson("/previews/{$t['preview']->id}/comments", commentOn($t, ['asset_id' => $other['banner']->id]))
        ->assertStatus(422);
    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)
        ->postJson("/previews/{$t['preview']->id}/comments", commentOn($other))
        ->assertStatus(422);
});

it('files a reply under its thread', function () {
    $t = reviewTree();
    [$guest, $cookie] = verifiedGuest();
    $root = Comment::create(commentOn($t) + ['preview_id' => $t['preview']->id, 'guest_id' => $guest->id]);

    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)
        ->postJson("/previews/{$t['preview']->id}/comments", ['feedback_id' => 0, 'asset_type' => 'gif', 'asset_id' => 0, 'parent_id' => $root->id, 'body' => 'Also the CTA'])
        ->assertCreated()
        ->assertJsonPath('parent_id', $root->id)
        ->assertJsonPath('asset_type', 'banner')
        ->assertJsonPath('asset_id', $t['banner']->id);
});

it('lets only the team resolve', function () {
    $t = reviewTree();
    [$guest, $cookie] = verifiedGuest();
    $c = Comment::create(commentOn($t) + ['preview_id' => $t['preview']->id, 'guest_id' => $guest->id]);
    $clientUser = User::factory()->admin()->create(['client_id' => $t['client']->id]);

    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)->postJson("/comments/{$c->id}/resolve")->assertStatus(403);
    $this->actingAs($clientUser)->postJson("/comments/{$c->id}/resolve")->assertStatus(403);

    $staff = staffUser();
    $this->actingAs($staff)->postJson("/comments/{$c->id}/resolve")
        ->assertOk()->assertJsonPath('resolved.by', $staff->name);
    $this->actingAs($staff)->postJson("/comments/{$c->id}/reopen")
        ->assertOk()->assertJsonPath('resolved', null);
});

it('keeps a login-required preview\'s comments private', function () {
    $t = reviewTree();
    $t['preview']->update(['requires_login' => true]);

    $this->getJson("/previews/{$t['preview']->id}/comments")->assertStatus(403);
});

describe('client round decisions', function () {
    it('approves the round as the guest, and says it was them', function () {
        $t = reviewTree();
        [$guest, $cookie] = verifiedGuest();

        $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)
            ->postJson("/review/rounds/{$t['round']->id}/approve", ['note' => 'Looks great'])
            ->assertOk()
            ->assertJsonPath('is_approved', true)
            ->assertJsonPath('approved_by', 'Sarah (talpa.nl)')
            ->assertJsonPath('approved_by_me', true);

        $round = $t['round']->fresh();
        expect($round->approved_by_guest)->toBe($guest->id)
            ->and($round->events()->first()->type)->toBe('approved')
            ->and($round->events()->first()->guest_id)->toBe($guest->id);

        // the team sees who approved
        $this->actingAs(staffUser())->getJson(route('previews.round.status', $t['round']->id))
            ->assertJsonPath('approved_by', 'Sarah (talpa.nl)')
            ->assertJsonPath('events.0.by', 'Sarah (talpa.nl)');
    });

    it('needs an identity to approve', function () {
        $t = reviewTree();

        $this->postJson("/review/rounds/{$t['round']->id}/approve")->assertStatus(401);
        expect($t['round']->fresh()->is_approved)->toBeFalsy();
    });

    it('withdraws with a reason, and not after delivery', function () {
        $t = reviewTree();
        [, $cookie] = verifiedGuest();
        $as = fn () => $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie);
        $as()->postJson("/review/rounds/{$t['round']->id}/approve");

        $as()->postJson("/review/rounds/{$t['round']->id}/withdraw", [])->assertStatus(422);
        $as()->postJson("/review/rounds/{$t['round']->id}/withdraw", ['note' => 'Typo on the CTA'])
            ->assertOk()->assertJsonPath('is_approved', false);

        $as()->postJson("/review/rounds/{$t['round']->id}/approve");
        $t['round']->refresh()->update(['is_delivered' => true]);
        $as()->postJson("/review/rounds/{$t['round']->id}/withdraw", ['note' => 'x'])->assertStatus(422);
    });

    it('reports an issue only on a delivered round', function () {
        $t = reviewTree();
        [, $cookie] = verifiedGuest();
        $as = fn () => $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie);

        $as()->postJson("/review/rounds/{$t['round']->id}/report-issue", ['note' => 'Missing backup'])->assertStatus(422);

        $t['round']->update(['is_approved' => true, 'is_delivered' => true]);
        $as()->postJson("/review/rounds/{$t['round']->id}/report-issue", ['note' => 'Missing backup'])->assertOk();

        expect($t['round']->events()->first()->type)->toBe('issue_reported');
    });
});
