<?php

namespace App\Services;

use App\Mail\GuestCodeMail;
use App\Models\Guest;
use App\Models\GuestCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Guests: clients who comment or approve in the viewer without an account.
 *
 *  1. requestCode(name, email) emails a 6-digit code (hashed in the DB,
 *     valid 10 minutes, 5 tries).
 *  2. verify(email, code) marks the guest verified and sets a device cookie
 *     for 30 days.
 *  3. current(request) reads that cookie on later requests.
 *
 * The cookie holds the guest id and an HMAC keyed by the guest's secret
 * (`remember_token`), and Laravel encrypts it with the app key. Rotating the
 * secret signs the guest out on every device.
 */
class GuestAuth
{
    public const COOKIE = 'p9_guest';
    public const DAYS = 30;
    public const CODE_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;

    public function requestCode(string $name, string $email, ?string $previewName = null): Guest
    {
        $email = Str::lower(trim($email));
        $guest = Guest::firstOrNew(['email' => $email]);
        $guest->name = trim($name);
        $guest->save();

        // Only the newest code works.
        $guest->codes()->whereNull('used_at')->update(['used_at' => now()]);

        $code = (string) random_int(100000, 999999);
        $guest->codes()->create([
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ]);

        Mail::to($email)->send(new GuestCodeMail($guest->name, $code, $previewName));

        return $guest;
    }

    /** @return string|null An error to show, or null when the code was right. */
    public function verify(string $email, string $code): ?string
    {
        $guest = Guest::where('email', Str::lower(trim($email)))->first();
        $row = $guest?->codes()->whereNull('used_at')->latest('id')->first();

        if (! $row || $row->expires_at->isPast() || $row->attempts >= self::MAX_ATTEMPTS) {
            return 'This code has expired. Send a new one.';
        }

        if (! Hash::check(trim($code), $row->code_hash)) {
            $row->increment('attempts');
            $left = self::MAX_ATTEMPTS - $row->attempts;

            return $left > 0 ? "That code is not right. {$left} ".($left === 1 ? 'try' : 'tries').' left.' : 'Too many wrong codes. Send a new one.';
        }

        $row->update(['used_at' => now()]);
        $guest->forceFill([
            'verified_at' => $guest->verified_at ?? now(),
            'remember_token' => $guest->remember_token ?: Str::random(60),
            'last_seen_at' => now(),
        ])->save();

        Cookie::queue(Cookie::make(self::COOKIE, $guest->id.'|'.$this->sign($guest), self::DAYS * 24 * 60, null, null, null, true, false, 'lax'));

        return null;
    }

    public function current(Request $request): ?Guest
    {
        [$id, $sig] = array_pad(explode('|', (string) $request->cookie(self::COOKIE), 2), 2, null);
        if (! ctype_digit((string) $id) || ! $sig) {
            return null;
        }

        $guest = Guest::find((int) $id);
        if (! $guest?->verified_at || ! $guest->remember_token || ! hash_equals($this->sign($guest), $sig)) {
            return null;
        }

        if (! $guest->last_seen_at || $guest->last_seen_at->lt(now()->subHour())) {
            $guest->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $guest;
    }

    public function forget(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    /** Sign the guest out everywhere. */
    public function signOutEverywhere(Guest $guest): void
    {
        $guest->forceFill(['remember_token' => Str::random(60)])->save();
    }

    private function sign(Guest $guest): string
    {
        return hash_hmac('sha256', 'guest:'.$guest->id, (string) $guest->remember_token);
    }
}
