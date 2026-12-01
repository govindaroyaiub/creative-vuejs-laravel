<?php

declare(strict_types=1);

namespace Tests\Feature\Client;

use App\Models\Client;
use App\Models\ColorPalette;
use App\Models\User;
use Database\Seeders\WadaPalettesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Themes are two accents (+ optional background / text overrides). No images.
 */
beforeEach(function () {
    $this->user = User::factory()->admin()->create();
});

it('creates a theme from two accents, switched off', function () {
    $this->actingAs($this->user)
        ->post(route('color-palettes-store'), ['name' => 'Launch', 'wada_no' => 215, 'primary' => '#006eb8', 'secondary' => '#bf5892'])
        ->assertSessionHasNoErrors();

    $p = ColorPalette::sole();
    expect($p->primary)->toBe('#006eb8')
        ->and($p->secondary)->toBe('#bf5892')
        ->and($p->wada_no)->toBe(215)
        ->and($p->status)->toBeFalse();
});

it('rejects colours that are not six-digit hex', function () {
    $this->actingAs($this->user)
        ->post(route('color-palettes-store'), ['name' => 'Bad', 'primary' => 'blue', 'secondary' => '#12345'])
        ->assertSessionHasErrors(['primary', 'secondary']);

    expect(ColorPalette::count())->toBe(0);
});

it('caps how many themes can be switched on', function () {
    ColorPalette::factory()->count(ColorPalette::MAX_ACTIVE)->create(['status' => true]);
    $off = ColorPalette::factory()->create(['status' => false]);

    $this->actingAs($this->user)
        ->put(route('color-palettes-toggle-status', $off->id), ['status' => true])
        ->assertSessionHasErrors('status');

    expect($off->fresh()->status)->toBeFalse();
});

it('keeps exactly one default, and never switches it off or deletes it', function () {
    $a = ColorPalette::factory()->create(['is_default' => true]);
    $b = ColorPalette::factory()->create(['status' => false]);

    $this->actingAs($this->user)->put(route('color-palettes-default', $b->id))->assertSessionHasNoErrors();
    expect($a->fresh()->is_default)->toBeFalse()
        ->and($b->fresh()->is_default)->toBeTrue()
        ->and($b->fresh()->status)->toBeTrue();

    $this->actingAs($this->user)->put(route('color-palettes-toggle-status', $b->id), ['status' => false])->assertSessionHasErrors('status');
    $this->actingAs($this->user)->delete(route('color-palettes-delete', $b->id))->assertSessionHasErrors('status');
    expect(ColorPalette::find($b->id))->not->toBeNull();
});

it('deleting a theme keeps its clients (they fall back to the default)', function () {
    $default = ColorPalette::factory()->create(['is_default' => true]);
    $doomed = ColorPalette::factory()->create();
    $client = Client::factory()->create(['color_palette_id' => $doomed->id]);

    $this->actingAs($this->user)->delete(route('color-palettes-delete', $doomed->id))->assertSessionHasNoErrors();

    expect(Client::find($client->id))->not->toBeNull()
        ->and($client->fresh()->color_palette_id)->toBeNull()
        ->and(ColorPalette::fallback()?->id)->toBe($default->id);
});

it('seeds the Wada themes with one default, and re-running changes nothing', function () {
    $this->seed(WadaPalettesSeeder::class);
    $this->seed(WadaPalettesSeeder::class);

    $n = count(WadaPalettesSeeder::THEMES);
    expect(ColorPalette::count())->toBe($n)
        ->and(ColorPalette::where('is_default', true)->value('wada_no'))->toBe(WadaPalettesSeeder::DEFAULT_WADA)
        ->and(ColorPalette::where('status', true)->count())->toBe($n)
        ->and($n)->toBeLessThanOrEqual(ColorPalette::MAX_ACTIVE);
});

it('re-running the seeder leaves themes the team made', function () {
    $mine = ColorPalette::factory()->create(['wada_no' => null]);
    $this->seed(WadaPalettesSeeder::class);

    expect(ColorPalette::find($mine->id))->not->toBeNull();
});

it('shows the Wada collection with the combinations already used as themes', function () {
    $this->seed(WadaPalettesSeeder::class);

    $this->actingAs($this->user)
        ->get(route('color-palettes-wada'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('ColorPalettes/Wada', false)
            ->where('used.313.name', 'Carmine, Yellow & Black'));
});
