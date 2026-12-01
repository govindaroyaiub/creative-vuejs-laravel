<?php

namespace Database\Seeders;

use App\Models\ColorPalette;
use Illuminate\Database\Seeder;

/**
 * The starting themes: nine combinations from Sanzo Wada's "A Dictionary of
 * Color Combinations" (Haishoku Soukan, 1933). Accent / Accent 2 are taken
 * straight from each combination; the rest of the theme is derived in
 * resources/js/lib/palette-theme.ts. Colour values from the open digital
 * edition of the book (159 colours, 348 combinations).
 *
 * Safe to re-run: themes are matched by combination number, and themes the
 * team made themselves (no combination number) are left alone.
 */
class WadaPalettesSeeder extends Seeder
{
    /** [combination, name, accent, accent 2, text override (optional)] */
    public const THEMES = [
        [266, 'Spectrum Red & Benzol Green', '#e31f26', '#00978d'],
        [122, 'Carmine & Benzol Green', '#cc1236', '#00978d'],
        [252, 'Sulphine Yellow & Eugenia Red', '#c19f2c', '#da525d'],
        [306, 'Benzol Green & Dull Viridian', '#00978d', '#009465'],
        [133, 'Citrine & Vandyke Red', '#b09f36', '#82241f'],
        [204, 'Rosolanc Purple & Cinnamon Rufous', '#b73f74', '#c27544'],
        [316, 'Dull Viridian & Vandyke Red', '#009465', '#82241f'],
        [215, 'Blue & Eupatorium Purple', '#006eb8', '#bf5892'],
        [345, 'Blue Violet & Hay\'s Russet', '#6450a1', '#793327'],
        // Red and black (Dirk): pure Carmine + Black, and Carmine + Yellow with black text.
        [117, 'Carmine & Black', '#cc1236', '#111314'],
        [313, 'Carmine, Yellow & Black', '#cc1236', '#fff200', '#111314'],
    ];

    public const DEFAULT_WADA = 215;

    public function run(): void
    {
        foreach (self::THEMES as $theme) {
            [$no, $name, $a1, $a2] = $theme;
            ColorPalette::updateOrCreate(
                ['wada_no' => $no],
                ['name' => $name, 'primary' => $a1, 'secondary' => $a2, 'text' => $theme[4] ?? null, 'status' => true],
            );
        }

        if (! ColorPalette::where('is_default', true)->exists()) {
            ColorPalette::where('wada_no', self::DEFAULT_WADA)->update(['is_default' => true, 'status' => true]);
        }
    }
}
