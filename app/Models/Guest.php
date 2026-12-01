<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A client without an account, known by an email they proved with a code
 * (App\Services\GuestAuth). Used to sign comments and approvals in the viewer.
 */
class Guest extends Model
{
    protected $fillable = ['name', 'email', 'verified_at', 'remember_token', 'last_seen_at'];

    protected $hidden = ['remember_token'];

    protected $casts = ['verified_at' => 'datetime', 'last_seen_at' => 'datetime'];

    public function codes()
    {
        return $this->hasMany(GuestCode::class);
    }

    /** "Sarah (talpa.nl)": the name plus the email's domain, so the team knows the company. */
    public function getLabelAttribute(): string
    {
        $domain = str_contains($this->email, '@') ? substr(strrchr($this->email, '@'), 1) : null;

        return $domain ? "{$this->name} ({$domain})" : $this->name;
    }
}
