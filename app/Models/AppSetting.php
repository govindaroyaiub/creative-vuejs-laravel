<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** App-wide switches (key → JSON value), changed by super_admin in the Access Manager. */
class AppSetting extends Model
{
    public const REGISTRATION_OPEN = 'registration_open';

    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = ['value' => 'json'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::where('key', $key)->first();

        return $row ? $row->value : $default;
    }

    public static function put(string $key, mixed $value, ?int $userId = null): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
    }

    /** Can people sign up on their own? Off unless a super_admin turned it on. */
    public static function registrationOpen(): bool
    {
        return (bool) static::get(self::REGISTRATION_OPEN, false);
    }
}
