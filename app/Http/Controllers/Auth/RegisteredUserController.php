<?php

namespace App\Http\Controllers\Auth;

use App\Events\NotificationCreated;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Self sign-up. Closed unless a super_admin opens it in the Access Manager
 * (AppSetting::registrationOpen). New accounts:
 *  - role "user", only the dashboard ("/"), no client: staff give more later
 *  - must verify their email before using the app (EnsureSignupVerified)
 *  - are announced to super_admins with a bell notification
 */
class RegisteredUserController extends Controller
{
    /** The sign-up page; 404 while registration is closed. */
    public function create(): Response
    {
        abort_unless(AppSetting::registrationOpen(), 404);

        return Inertia::render('auth/Register');
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(AppSetting::registrationOpen(), 404);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'user',
            'permissions' => ['/'],
        ]);
        $user->forceFill(['signed_up_at' => now()])->save();

        $user->sendEmailVerificationNotification();
        $this->tellSuperAdmins($user);

        Auth::login($user);

        return to_route('verification.notice');
    }

    private function tellSuperAdmins(User $user): void
    {
        foreach (User::where('role', 'super_admin')->get() as $admin) {
            $note = Notification::create([
                'user_id' => $admin->id,
                'type' => 'user_registered',
                'title' => 'New sign-up',
                'message' => "{$user->name} ({$user->email}) signed up. They can see the dashboard only until you give them more access.",
                'data' => ['user_id' => $user->id],
                'link' => '/user-managements/users',
                'actor_id' => $user->id,
                'is_read' => false,
            ]);
            broadcast(new NotificationCreated($note))->toOthers();
        }
    }
}
