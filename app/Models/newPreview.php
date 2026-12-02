<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Client;
use App\Models\User;
use App\Models\ColorPalette;
use App\Models\newCategory;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class newPreview extends Model
{
    use HasFactory;
    use LogsActivity;

    protected static $logAttributes = ['*']; // logs all attributes
    protected static $logName = 'Preview'; // name for this log

    protected $casts = [
        'team_members' => 'array',
    ];

    protected $fillable = [
        'slug',
        'name',
        'client_id',
        'header_logo_id',
        'team_members',
        'uploader_id',
        'color_palette_id',
        'requires_login',
        'show_planetnine_logo',
        'show_sidebar_logo',
        'show_footer',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->useLogName('Preview');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    public function colorPalette()
    {
        return $this->belongsTo(ColorPalette::class);
    }

    /** The theme to show: the preview's own, else its client's, else the default theme. */
    /**
     * Who may view this preview (viewer pages, their data and their files).
     *
     * A public preview: anyone with the link. A login-required one: Planet
     * Nine staff, users of the preview's own client, and the users listed in
     * its team_members; any other account is refused, not just logged-out
     * visitors.
     */
    public function canBeViewedBy(?User $user): bool
    {
        if (! $this->requires_login) {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($user->client_id && (int) $user->client_id === (int) $this->client_id) {
            return true;
        }
        if (in_array((int) $user->id, array_map('intval', (array) ($this->team_members ?? [])), true)) {
            return true;
        }

        return $user->client_id && Client::whereKey($user->client_id)->where('name', 'Planet Nine')->exists();
    }

    public function themePalette(): ?ColorPalette
    {
        return ColorPalette::find($this->color_palette_id)
            ?? ($this->client_id ? Client::find($this->client_id)?->colorPalette : null)
            ?? ColorPalette::fallback();
    }

    public function categories()
    {
        return $this->hasMany(newCategory::class, 'preview_id');
    }
}
