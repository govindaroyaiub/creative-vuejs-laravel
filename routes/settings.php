<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SidebarController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/Appearance');
    })->name('appearance');

    // Per-user sidebar customisation — order + visibility of items.
    Route::get('settings/sidebar', [SidebarController::class, 'edit'])->name('sidebar.edit');
    Route::put('settings/sidebar', [SidebarController::class, 'update'])->name('sidebar.update');
    Route::delete('settings/sidebar', [SidebarController::class, 'destroy'])->name('sidebar.reset');

    // Two-factor (Fortify): turning it on/off and the recovery codes go
    // through Fortify's /user/two-factor-* endpoints from this page.
    Route::get('settings/security', function (\Illuminate\Http\Request $request) {
        $user = $request->user();

        return Inertia::render('settings/Security', [
            'twoFactorEnabled' => $user->hasEnabledTwoFactorAuthentication(),
            // Turned on but the first code not entered yet.
            'twoFactorPending' => ! is_null($user->two_factor_secret) && is_null($user->two_factor_confirmed_at),
        ]);
    })->name('security.edit');
});

// The code step after a correct password (only while a login is waiting for it).
Route::middleware('guest')->get('two-factor-challenge', function (\Illuminate\Http\Request $request) {
    if (! $request->session()->has('login.id')) {
        return redirect()->route('login');
    }

    return Inertia::render('auth/TwoFactorChallenge');
})->name('two-factor.login');
