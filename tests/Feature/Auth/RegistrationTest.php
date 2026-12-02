<?php

declare(strict_types=1);

use App\Models\AppSetting;
use App\Models\Notification as BellNotification;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

function signUp(object $t)
{
    return $t->post('/register', [
        'name' => 'Sarah',
        'email' => 'sarah@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);
}

describe('closed (default)', function () {
    it('has no sign-up page and no link on the login page', function () {
        $this->get('/register')->assertNotFound();
        signUp($this)->assertNotFound();
        $this->get('/login')->assertInertia(fn ($p) => $p->where('canRegister', false));
        expect(User::count())->toBe(0);
    });
});

describe('open', function () {
    beforeEach(function () {
        Event::fake();
        Notification::fake();
        AppSetting::put(AppSetting::REGISTRATION_OPEN, true);
    });

    it('shows the page and the link', function () {
        $this->get('/register')->assertOk();
        $this->get('/login')->assertInertia(fn ($p) => $p->where('canRegister', true));
    });

    it('signs up a plain user with the dashboard only, and asks to verify the email', function () {
        signUp($this)->assertRedirect(route('verification.notice'));

        $user = User::sole();
        expect($user->role)->toBe('user')
            ->and($user->permissions)->toBe(['/'])
            ->and($user->client_id)->toBeNull()
            ->and($user->signed_up_at)->not->toBeNull();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertAuthenticatedAs($user);
    });

    it('keeps an unverified sign-up on the verify page, then lets them in', function () {
        signUp($this);
        $user = User::sole();

        $this->get('/dashboard')->assertRedirect(route('verification.notice'));

        $verify = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($verify);
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
        $this->get('/dashboard')->assertOk();
    });

    it('tells super admins about a new sign-up', function () {
        $admin = User::factory()->create(['role' => 'super_admin']);
        signUp($this);

        expect(BellNotification::where('user_id', $admin->id)->where('type', 'user_registered')->exists())->toBeTrue();
    });

    it('does not affect accounts made by staff', function () {
        $staffMade = User::factory()->unverified()->create(['permissions' => ['/']]);

        $this->actingAs($staffMade)->get('/dashboard')->assertOk();
    });
});

describe('the switch', function () {
    it('is for super admins only', function () {
        $admin = User::factory()->create(['role' => 'admin', 'permissions' => ['*']]);
        $this->actingAs($admin)->put('/user-managements/registration', ['open' => true])->assertForbidden();
        $this->actingAs($admin)->get('/user-managements/registration')->assertForbidden();

        $super = User::factory()->create(['role' => 'super_admin', 'permissions' => ['*']]);
        $this->actingAs($super)->put('/user-managements/registration', ['open' => true])->assertRedirect();
        expect(AppSetting::registrationOpen())->toBeTrue();
        $this->actingAs($super)->get('/user-managements/registration')->assertOk();
    });
});

it('shows the same login page at / and /login', function () {
    AppSetting::put(AppSetting::REGISTRATION_OPEN, true);

    $this->get('/')->assertInertia(fn ($p) => $p->component('auth/Login')->where('canRegister', true)->has('canResetPassword'));
    $this->get('/login')->assertInertia(fn ($p) => $p->component('auth/Login')->where('canRegister', true)->has('canResetPassword'));
});
