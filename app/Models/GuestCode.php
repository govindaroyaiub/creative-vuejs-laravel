<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A 6-digit code sent by email, stored hashed. See App\Services\GuestAuth. */
class GuestCode extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['guest_id', 'code_hash', 'attempts', 'expires_at', 'used_at'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime', 'created_at' => 'datetime'];

    public function guest()
    {
        return $this->belongsTo(Guest::class);
    }
}
