<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

/** A user with confirmed two-factor, and its secret (to make codes like the app does). */
function userWithTwoFactor(): array
{
    $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
    $user = User::factory()->create(['password' => bcrypt('secret-pass')]);
    $user->forceFill([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaaa-bbbbb', 'ccccc-ddddd'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return [$user, $secret];
}

it('asks for the code after a correct password, and is not logged in yet', function () {
    [$user] = userWithTwoFactor();

    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    $this->get(route('two-factor.login'))->assertOk();
});

it('logs in with the right code', function () {
    [$user, $secret] = userWithTwoFactor();
    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass']);

    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA())->getCurrentOtp($secret)]);

    $this->assertAuthenticatedAs($user);
});

it('refuses a wrong code', function () {
    [$user] = userWithTwoFactor();
    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass']);

    $this->post(route('two-factor.login.store'), ['code' => '000000']);

    $this->assertGuest();
});

it('accepts a recovery code once', function () {
    [$user] = userWithTwoFactor();
    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass']);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaa-bbbbb']);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->recoveryCodes())->not->toContain('aaaaa-bbbbb');
});

it('logs in straight away without two-factor', function () {
    $user = User::factory()->create(['password' => bcrypt('secret-pass')]);

    $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass'])->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

it('sends the code page back to login when no login is waiting', function () {
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
});

it('shows the security settings page', function () {
    $this->actingAs(User::factory()->create())->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('settings/Security')->where('twoFactorEnabled', false));
});
