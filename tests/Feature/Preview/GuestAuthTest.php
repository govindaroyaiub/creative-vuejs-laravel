<?php

declare(strict_types=1);

use App\Mail\GuestCodeMail;
use App\Models\Guest;
use App\Services\GuestAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    RateLimiter::clear('guest-code:sarah@talpa.nl');
});

/** Ask for a code and return it, read from the faked email. */
function askCode(object $t, string $email = 'Sarah@Talpa.nl'): string
{
    $t->postJson('/guest/code', ['name' => 'Sarah', 'email' => $email])->assertOk();
    $code = null;
    Mail::assertSent(GuestCodeMail::class, function ($m) use (&$code) {
        $code = $m->code;

        return true;
    });

    return $code;
}

it('emails a code and signs the guest in with it', function () {
    $code = askCode($this);

    $res = $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $code])
        ->assertOk()
        ->assertJsonPath('label', 'Sarah (talpa.nl)')
        ->assertCookie(GuestAuth::COOKIE);

    // The device cookie identifies them on later requests.
    $cookie = $res->getCookie(GuestAuth::COOKIE)->getValue();
    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)->getJson('/guest/me')
        ->assertJsonPath('kind', 'guest')
        ->assertJsonPath('email', 'sarah@talpa.nl');

    expect(Guest::sole()->verified_at)->not->toBeNull();
});

it('stores codes hashed, never in plain text', function () {
    $code = askCode($this);

    expect(\App\Models\GuestCode::sole()->code_hash)->not->toContain($code);
});

it('counts down wrong codes and then refuses even the right one', function () {
    $code = askCode($this);
    $wrong = $code === '111111' ? '222222' : '111111';

    $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $wrong])
        ->assertStatus(422)->assertJsonPath('message', 'That code is not right. 4 tries left.');
    foreach (range(1, 4) as $_) {
        $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $wrong]);
    }

    $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $code])
        ->assertStatus(422)->assertJsonPath('message', 'This code has expired. Send a new one.');
});

it('refuses an expired code', function () {
    $code = askCode($this);
    $this->travel(11)->minutes();

    $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $code])->assertStatus(422);
});

it('only the newest code works', function () {
    $first = askCode($this);
    RateLimiter::clear('guest-code:sarah@talpa.nl');
    Mail::fake();
    $second = askCode($this);

    if ($first !== $second) {
        $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $first])->assertStatus(422);
    }
    $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $second])->assertOk();
});

it('asks to wait before sending another code', function () {
    askCode($this);

    $this->postJson('/guest/code', ['name' => 'Sarah', 'email' => 'sarah@talpa.nl'])->assertStatus(429);
});

it('ignores a forged cookie', function () {
    $code = askCode($this);
    $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $code]);
    $id = Guest::sole()->id;

    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $id.'|forged')->getJson('/guest/me')->assertExactJson([]);
});

it('signs out', function () {
    $code = askCode($this);
    $cookie = $this->postJson('/guest/verify', ['email' => 'sarah@talpa.nl', 'code' => $code])->getCookie(GuestAuth::COOKIE)->getValue();

    $this->withCredentials()->withCookie(GuestAuth::COOKIE, $cookie)->postJson('/guest/logout')->assertCookieExpired(GuestAuth::COOKIE);
});
