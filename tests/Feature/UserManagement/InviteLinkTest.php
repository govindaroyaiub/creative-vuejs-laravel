<?php

declare(strict_types=1);

use App\Mail\WelcomeInviteMail;
use App\Models\Designation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(fn () => Mail::fake());

/** Create a user through the Access Manager; returns [user, invite link]. */
function invite(object $t, bool $sendMail = true): array
{
    $super = User::factory()->create(['role' => 'super_admin', 'permissions' => ['*']]);
    $res = $t->actingAs($super)->postJson(route('user-managements-users-create'), [
        'name' => 'Anna', 'email' => 'anna@example.com', 'role' => 'user', 'send_mail' => $sendMail,
    ])->assertOk();
    auth()->logout();

    return [User::where('email', 'anna@example.com')->sole(), $res->json('inviteLink')];
}

it('emails a signed invite link', function () {
    [, $link] = invite($this);

    expect($link)->toContain('signature=');
    Mail::assertQueued(WelcomeInviteMail::class, fn ($m) => $m->hasTo('anna@example.com') && $m->link === $link);
});

it('refuses a guessed or edited link', function () {
    [$user] = invite($this);

    $this->get("/welcome-to-planetnine/register?user={$user->id}")->assertForbidden();
});

it('refuses an expired link', function () {
    [, $link] = invite($this);
    $this->travel(8)->days();

    $this->get($link)->assertForbidden();
});

it('sets the password once, through the link only', function () {
    [$user, $link] = invite($this);
    $designation = Designation::create(['name' => 'Designer']);

    // posting without opening the link is refused
    $this->post(route('welcome-to-planetnine-register-post'), ['designation' => $designation->id, 'password' => 'Secret-pass-1', 'password_confirmation' => 'Secret-pass-1'])
        ->assertForbidden();

    $this->get($link)->assertOk();
    $this->post(route('welcome-to-planetnine-register-post'), ['designation' => $designation->id, 'password' => 'Secret-pass-1', 'password_confirmation' => 'Secret-pass-1'])
        ->assertRedirect(route('login'));
    expect(Hash::check('Secret-pass-1', $user->fresh()->password))->toBeTrue();

    // the same link cannot be used again
    $this->get($link)->assertForbidden();
});
