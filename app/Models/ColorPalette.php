<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A preview theme: two accents (often a Sanzo Wada combination). Everything
 * else (background, cards, text, the dark version) is derived on the frontend
 * by resources/js/lib/palette-theme.ts unless `background` / `text` override it.
 * Themes colour only the interface, never the creatives.
 *
 * Columns: primary = Accent, secondary = Accent 2.
 */
class ColorPalette extends Model
{
    use HasFactory;

    /** How many themes can be switched on at once (the viewer's theme picker shows these). */
    public const MAX_ACTIVE = 12;

    protected $fillable = [
        'name',
        'wada_no',
        'primary',
        'secondary',
        'background',
        'text',
        'status',
        'is_default',
    ];

    protected $casts = [
        'status' => 'boolean',
        'is_default' => 'boolean',
        'wada_no' => 'integer',
    ];

    public function clients()
    {
        return $this->hasMany(Client::class);
    }

    /** The theme used when a preview and its client have none. */
    public static function fallback(): ?self
    {
        return static::where('is_default', true)->first() ?? static::where('status', true)->orderBy('id')->first();
    }

    /**
     * The palette in the shape the existing viewers read (Show, Show2, Update2):
     * the old slot names are filled from the two accents, so those pages keep
     * working until they are rebuilt on the new tokens.
     */
    public function toViewArray(): array
    {
        $a1 = $this->primary;
        $a2 = $this->secondary ?: $this->primary;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'wada_no' => $this->wada_no,
            'primary' => $a1,
            'secondary' => $a2,
            'background' => $this->background,
            'text' => $this->text,
            // legacy slots
            'tertiary' => $a2,
            'quaternary' => '#e5e7eb',
            'quinary' => $a1,
            'senary' => $a2,
            'septenary' => $a1,
        ];
    }
}
