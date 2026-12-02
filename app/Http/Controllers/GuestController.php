<?php

namespace App\Http\Controllers;

use App\Models\newPreview;
use App\Services\GuestAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The viewer's "who are you?" step (see App\Services\GuestAuth). Public:
 * these run before the person has any account.
 */
class GuestController extends Controller
{
    public function __construct(private GuestAuth $guests) {}

    /** Who the viewer is: a logged-in user, a verified guest, or nobody yet. */
    public function me(Request $request)
    {
        return response()->json($this->identity($request));
    }

    public function requestCode(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|email:rfc|max:191',
            'preview_id' => 'nullable|integer',
        ]);
        $email = Str::lower(trim($data['email']));

        // One code per 30 s per address, and a cap per network.
        foreach (['guest-code:'.$email => [1, 30], 'guest-code-ip:'.$request->ip() => [10, 3600]] as $key => [$max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return response()->json(['message' => 'Please wait '.RateLimiter::availableIn($key).' s before asking for another code.'], 429);
            }
            RateLimiter::hit($key, $decay);
        }

        $previewName = ! empty($data['preview_id']) ? newPreview::whereKey($data['preview_id'])->value('name') : null;
        $this->guests->requestCode($data['name'], $email, $previewName);

        return response()->json(['sent' => true, 'email' => $email, 'minutes' => GuestAuth::CODE_MINUTES]);
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['email' => 'required|email:rfc', 'code' => 'required|digits:6']);

        $key = 'guest-verify-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json(['message' => 'Too many tries. Wait a few minutes.'], 429);
        }
        RateLimiter::hit($key, 600);

        if ($error = $this->guests->verify($data['email'], $data['code'])) {
            return response()->json(['message' => $error], 422);
        }

        $guest = \App\Models\Guest::where('email', Str::lower(trim($data['email'])))->first();

        return response()->json(['kind' => 'guest', 'name' => $guest->name, 'email' => $guest->email, 'label' => $guest->label, 'team' => false]);
    }

    public function logout()
    {
        $this->guests->forget();

        return response()->json(['kind' => null]);
    }

    /**
     * For Inertia props too: the viewer's identity, or null. `team` (can
     * resolve comments) is only known with a preview.
     */
    public function identity(Request $request, ?newPreview $preview = null): ?array
    {
        if ($user = Auth::user()) {
            $team = $preview ? \App\Support\PreviewTeam::has($user, $preview) : false;

            return ['kind' => 'user', 'name' => $user->name, 'email' => $user->email, 'label' => $user->label, 'team' => $team];
        }
        if ($guest = $this->guests->current($request)) {
            return ['kind' => 'guest', 'name' => $guest->name, 'email' => $guest->email, 'label' => $guest->label, 'team' => false];
        }

        return null;
    }
}
