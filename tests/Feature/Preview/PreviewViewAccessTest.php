<?php

declare(strict_types=1);

use App\Models\Client;
use App\Models\User;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Helpers/review.php';

/** A login-required Talpa preview, plus one user of each kind. */
function gatedPreview(): array
{
    $t = reviewTree(); // client "Talpa"
    $t['preview']->update(['requires_login' => true]);

    return $t + [
        'staff' => staffUser(),
        'talpa' => User::factory()->create(['client_id' => $t['client']->id]),
        'dirk' => User::factory()->create(['client_id' => Client::factory()->create(['name' => 'Dirk'])->id]),
    ];
}

it('opens a login-required preview only for staff, the client\'s users and the team', function () {
    $t = gatedPreview();
    $freelancer = User::factory()->create(['client_id' => Client::factory()->create(['name' => 'Studio X'])->id]);
    $t['preview']->update(['team_members' => [$freelancer->id]]);
    $slug = $t['preview']->slug;

    foreach (['staff', 'talpa'] as $who) {
        $this->actingAs($t[$who])->get("/previews/review/{$slug}")->assertOk();
    }
    $this->actingAs($freelancer)->get("/previews/show2/{$slug}")->assertOk();

    // Another company's account: logged in, still refused.
    $this->actingAs($t['dirk'])->get("/previews/review/{$slug}")->assertForbidden();
    $this->actingAs($t['dirk'])->get("/previews/show2/{$slug}")->assertForbidden();
    $this->actingAs($t['dirk'])->get("/previews/show/{$slug}")->assertForbidden();
});

it('refuses the other company\'s account the data and the files too', function () {
    $t = gatedPreview();
    Cache::flush();
    File::ensureDirectoryExists(Media::path('uploads/banners/x'));
    File::put(Media::path('uploads/banners/x/index.html'), 'ad');

    $this->actingAs($t['dirk'])->getJson("/preview/renderCategories/{$t['preview']->id}")->assertForbidden();
    $this->actingAs($t['dirk'])->getJson("/previews/{$t['preview']->id}/comments")->assertForbidden();
    $this->actingAs($t['dirk'])->get('/uploads/banners/x/index.html')->assertNotFound();

    $this->actingAs($t['talpa'])->get('/uploads/banners/x/index.html')->assertOk();
    @unlink(Media::path('uploads/banners/x/index.html'));
});

it('keeps public previews open to anyone', function () {
    $t = reviewTree();
    $dirk = User::factory()->create(['client_id' => Client::factory()->create(['name' => 'Dirk'])->id]);

    $this->get("/previews/review/{$t['preview']->slug}")->assertOk();
    $this->actingAs($dirk)->get("/previews/review/{$t['preview']->slug}")->assertOk();
});
