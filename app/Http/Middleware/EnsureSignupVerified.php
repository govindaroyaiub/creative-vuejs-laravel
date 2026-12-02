<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * People who signed up themselves (users.signed_up_at) must click the link in
 * their verification email before they can use the app; until then only the
 * "verify your email" page, resending the email and logging out work.
 * Accounts created by staff are not affected.
 */
class EnsureSignupVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->signed_up_at && ! $user->hasVerifiedEmail()
            && ! $request->routeIs('verification.*', 'logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Please verify your email address first.'], 403)
                : redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
