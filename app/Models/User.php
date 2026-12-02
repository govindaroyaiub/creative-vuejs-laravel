<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use App\Models\Designation;
use App\Models\Client;

class User extends Authenticatable
{
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'designation',
        'role',         // ✅ added
        'permissions',  // ✅ added
        'client_id',  // ✅ added
        'timezone_preferences',  // ✅ added
        'nav_preferences', // per-user sidebar order + visibility
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'signed_up_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array', // ✅ important!
            'timezone_preferences' => 'array', // ✅ important!
            'nav_preferences' => 'array',
        ];
    }

    public function designation()
    {
        return $this->belongsTo(Designation::class, 'designation');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * How the user is named next to their comments, approvals and history:
     * "Mark (Dirk)" for a client's account, just the name for Planet Nine
     * staff (and for accounts without a company).
     */
    public function getLabelAttribute(): string
    {
        $company = $this->relationLoaded('client')
            ? $this->client?->name
            : ($this->client_id ? Client::whereKey($this->client_id)->value('name') : null);

        return $company && $company !== 'Planet Nine' ? "{$this->name} ({$company})" : $this->name;
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    // ✅ NEW: Helper to check if user can access a route
    public function canAccess($route)
    {
        if (is_array($this->permissions)) {
            // Check for wildcard permission
            if (in_array('*', $this->permissions)) {
                return true;
            }
            // Check for specific route permission
            return in_array($route, $this->permissions);
        }
        return false;
    }
}
