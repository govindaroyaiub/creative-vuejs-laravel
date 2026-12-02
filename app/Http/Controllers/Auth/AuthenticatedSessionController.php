<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            // super_admin's switch in the Access Manager
            'canRegister' => \App\Models\AppSetting::registrationOpen(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Two-factor on: the password was right, but they are not in yet.
        // Log out again and hand over to Fortify's code step, which reads
        // login.id / login.remember from the session (two-factor.login).
        $user = $request->user();
        if ($user && $user->hasEnabledTwoFactorAuthentication()) {
            Auth::guard('web')->logout();
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => $request->boolean('remember'),
            ]);

            return redirect()->route('two-factor.login');
        }

        $request->session()->regenerate();

        // One-shot flag picked up by AppLayout to render the welcome banner
        // on the first authenticated page after login. The flash auto-clears
        // on the next request so the banner only fires per-login, not per-visit.
        $request->session()->flash('welcome_back', true);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
