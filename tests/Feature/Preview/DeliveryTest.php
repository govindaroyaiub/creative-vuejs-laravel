<?php

declare(strict_types=1);

namespace Tests\Feature\Preview;

use App\Models\BannerSize;
use App\Models\Client;
use App\Models\FileTransfer;
use App\Models\User;
use App\Models\newBanner;
use App\Models\newCategory;
use App\Models\newFeedback;
use App\Models\newFeedbackSet;
use App\Models\newPreview;
use App\Models\newVersion;
use App\Services\Delivery\DeliveryBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

/** Real files on disk (public/), removed after each test. */
beforeEach(function () {
    $this->dirs = [];
    $this->staff = User::factory()->admin()->create([
        'client_id' => Client::factory()->create(['name' => 'Planet Nine'])->id,
    ]);
});
afterEach(function () {
    foreach ($this->dirs as $d) File::deleteDirectory(\App\Support\Media::path($d));
    foreach (FileTransfer::pluck('slug') as $slug) File::deleteDirectory(\App\Support\Media::path('Transfer Files/'.$slug));
    foreach (newBanner::whereNotNull('backup_path')->pluck('backup_path') as $p) @unlink(\App\Support\Media::path($p));
});

/**
 * A banner round: Version A (named "Retail") with Sets "Teaser" and "Main",
 * plus an unnamed Version with one Set. Each banner folder holds index.html.
 */
function deliveryRound(object $t, string $previewName = 'Talpa - Summer Ending Soon 25-26'): array
{
    $preview = newPreview::factory()->create(['name' => $previewName]);
    $category = newCategory::create(['preview_id' => $preview->id, 'name' => 'Banners', 'type' => 'banner', 'is_active' => true]);
    // Approved: only an approved round can be delivered.
    $round = newFeedback::create(['category_id' => $category->id, 'name' => 'Round 2', 'description' => 'x', 'is_active' => true, 'is_approved' => true, 'approved_at' => now()]);
    $s300 = BannerSize::create(['width' => 300, 'height' => 250]);
    $s600 = BannerSize::create(['width' => 300, 'height' => 600]);

    $make = function (int $setId, BannerSize $size, int $pos) use ($t) {
        $dir = 'uploads/banners/test-delivery-'.uniqid();
        $t->dirs[] = $dir;
        File::ensureDirectoryExists(\App\Support\Media::path($dir.'/img'));
        File::put(\App\Support\Media::path($dir.'/index.html'), '<html>banner</html>');
        File::put(\App\Support\Media::path($dir.'/img/a.png'), 'png');

        return newBanner::create(['version_id' => $setId, 'name' => 'b', 'path' => $dir.'/', 'size_id' => $size->id, 'file_size' => '1 KB', 'position' => $pos]);
    };

    $vA = newFeedbackSet::create(['feedback_id' => $round->id, 'name' => 'Retail']);
    $teaser = newVersion::create(['feedback_set_id' => $vA->id, 'name' => 'Teaser']);
    $main = newVersion::create(['feedback_set_id' => $vA->id, 'name' => 'Main']);
    $vB = newFeedbackSet::create(['feedback_id' => $round->id, 'name' => null]);
    $only = newVersion::create(['feedback_set_id' => $vB->id, 'name' => null]);

    $banners = [
        $make($teaser->id, $s300, 1), $make($teaser->id, $s600, 2),
        $make($main->id, $s300, 1),
        $make($only->id, $s300, 1), $make($only->id, $s300, 2), // same size twice
    ];

    return compact('preview', 'category', 'round', 'banners');
}

it('bundles each Version into a mother zip, Sets as folders inside', function () {
    ['round' => $round] = deliveryRound($this);
    $plan = app(DeliveryBuilder::class)->plan($round);
    $main = collect($plan['items'])->where('kind', 'main');

    expect($plan['root'])->toBe('Talpa_-_Summer_Ending_Soon_25-26')
        // two Versions → one mother zip each; the unnamed one is "Version_A/B" by position
        ->and($plan['bundles'])->toBe(['Talpa_-_Summer_Ending_Soon_25-26_Retail', 'Talpa_-_Summer_Ending_Soon_25-26_Version_B'])
        // Retail has two Sets → folders; the other Version has one → no folder
        ->and($main->where('bundle', 'Talpa_-_Summer_Ending_Soon_25-26_Retail')->pluck('folder')->unique()->values()->all())->toBe(['Teaser', 'Main'])
        ->and($main->where('bundle', 'Talpa_-_Summer_Ending_Soon_25-26_Version_B')->pluck('folder')->unique()->values()->all())->toBe([''])
        ->and($main->first()['name'])->toBe('Talpa_-_Summer_Ending_Soon_25-26_300x250.zip')
        ->and($main->where('bundle', 'Talpa_-_Summer_Ending_Soon_25-26_Version_B')->pluck('name')->all())
            ->toBe(['Talpa_-_Summer_Ending_Soon_25-26_300x250.zip', 'Talpa_-_Summer_Ending_Soon_25-26_300x250_2.zip'])
        ->and($plan['missingBackups'])->toHaveCount(5);
});

it('a round with one Version is a single _All zip', function () {
    ['round' => $round] = deliveryRound($this);
    \App\Models\newFeedbackSet::where('feedback_id', $round->id)->whereNull('name')->each(fn ($v) => $v->delete());

    expect(app(DeliveryBuilder::class)->plan($round->fresh())['bundles'])->toBe(['Talpa_-_Summer_Ending_Soon_25-26_All']);
});

it('adds Version and Set names only when asked and only when they exist', function () {
    ['round' => $round] = deliveryRound($this);
    $names = collect(app(DeliveryBuilder::class)->plan($round, true, true)['items'])->where('kind', 'main')->pluck('name');

    expect($names->first())->toBe('Talpa_-_Summer_Ending_Soon_25-26_Retail_Teaser_300x250.zip')
        ->and($names->last())->toBe('Talpa_-_Summer_Ending_Soon_25-26_300x250_2.zip'); // unnamed: nothing added
});

it('refuses to deliver while banners lack backups', function () {
    ['round' => $round] = deliveryRound($this);

    $this->actingAs($this->staff)
        ->postJson(route('previews.delivery.deliver', $round->id), ['transfer_name' => 'T'])
        ->assertStatus(422);

    expect(FileTransfer::count())->toBe(0)->and($round->fresh()->is_delivered)->toBeFalsy();
});

it('delivers: re-zips banners, adds backups, marks the round delivered', function () {
    ['round' => $round, 'banners' => $banners, 'category' => $category] = deliveryRound($this);
    foreach ($banners as $b) {
        $this->actingAs($this->staff)
            ->post(route('previews.banner.backup', $b->id), ['file' => UploadedFile::fake()->image('backup.jpg', 300, 250)])
            ->assertOk();
    }

    $res = $this->actingAs($this->staff)
        ->postJson(route('previews.delivery.deliver', $round->id), ['transfer_name' => 'Talpa – Banners – Round 2', 'client_name' => 'Talpa'])
        ->assertOk()
        ->json();

    $transfer = FileTransfer::where('slug', $res['slug'])->firstOrFail();
    $bundles = $transfer->items()->pluck('name')->all();

    // the Retail mother zip: same-named folder, Set folders, banner zip + backup
    $mother = new \ZipArchive();
    $mother->open(\App\Support\Media::path($transfer->items()->first()->path));
    $inner = 'Talpa_-_Summer_Ending_Soon_25-26_Retail/Teaser/Talpa_-_Summer_Ending_Soon_25-26_300x250.zip';

    expect($bundles)->toBe(['Talpa_-_Summer_Ending_Soon_25-26_Retail.zip', 'Talpa_-_Summer_Ending_Soon_25-26_Version_B.zip'])
        ->and($mother->locateName($inner))->not->toBeFalse()
        ->and($mother->locateName('Talpa_-_Summer_Ending_Soon_25-26_Retail/Teaser/backup_300x250.jpg'))->not->toBeFalse();

    // the banner zip inside the mother zip still holds the banner's own files
    $tmp = tempnam(sys_get_temp_dir(), 'bz');
    file_put_contents($tmp, $mother->getFromName($inner));
    $banner = new \ZipArchive();
    $banner->open($tmp);
    expect($banner->locateName('index.html'))->not->toBeFalse()
        ->and($banner->locateName('img/a.png'))->not->toBeFalse();
    $banner->close();
    @unlink($tmp);
    $mother->close();

    expect($round->fresh()->is_delivered)->toBeTruthy()
        ->and($category->fresh()->file_transfer_id)->toBe($transfer->id)
        ->and($transfer->feedback_id)->toBe($round->id)
        ->and(count($transfer->options['contents']))->toBe(10)
        ->and(is_dir(storage_path('app/delivery-tmp/'.$transfer->slug)))->toBeFalse();
});

it('serves the plan the Update page modal reads', function () {
    ['round' => $round] = deliveryRound($this);

    $this->actingAs($this->staff)
        ->getJson(route('previews.delivery.plan', $round->id).'?version_name=0&set_name=0')
        ->assertOk()
        ->assertJsonPath('root', 'Talpa_-_Summer_Ending_Soon_25-26')
        ->assertJsonPath('type', 'banner')
        ->assertJsonPath('isApproved', true)
        ->assertJsonPath('isDelivered', false)
        ->assertJsonPath('hasVersionNames', true)
        // real names for the option cards; unnamed ones left out
        ->assertJsonPath('versionNames', ['Retail'])
        ->assertJsonPath('setNames', ['Teaser', 'Main'])
        ->assertJsonCount(5, 'banners')
        ->assertJsonCount(5, 'missingBackups');
});

it('suggests a transfer name without the round', function () {
    ['round' => $round] = deliveryRound($this);

    $this->actingAs($this->staff)
        ->getJson(route('previews.delivery.plan', $round->id))
        ->assertJsonPath('defaults.transfer_name', 'Talpa - Summer Ending Soon 25-26 – Banners');
});

it('deleting a transfer removes its folder; banner backups stay for reuse', function () {
    ['round' => $round, 'banners' => $banners] = deliveryRound($this);
    foreach ($banners as $b) {
        $this->actingAs($this->staff)->post(route('previews.banner.backup', $b->id), ['file' => UploadedFile::fake()->image('b.jpg', 300, 250)]);
    }
    $slug = $this->actingAs($this->staff)->postJson(route('previews.delivery.deliver', $round->id), ['transfer_name' => 'T'])->json('slug');
    $transfer = FileTransfer::where('slug', $slug)->firstOrFail();
    expect(is_dir(\App\Support\Media::path('Transfer Files/'.$slug)))->toBeTrue();

    $transfer->delete();

    expect(is_dir(\App\Support\Media::path('Transfer Files/'.$slug)))->toBeFalse()
        ->and(is_file(\App\Support\Media::path($banners[0]->fresh()->backup_path)))->toBeTrue();
});

it('deleting a banner removes its backup image', function () {
    ['banners' => $banners] = deliveryRound($this);
    $this->actingAs($this->staff)->post(route('previews.banner.backup', $banners[0]->id), ['file' => UploadedFile::fake()->image('b.jpg', 300, 250)]);
    $path = \App\Support\Media::path($banners[0]->fresh()->backup_path);
    expect(is_file($path))->toBeTrue();

    $banners[0]->fresh()->delete();

    expect(is_file($path))->toBeFalse();
});

/** Upload a backup for every banner, then deliver; returns the transfer. */
function deliverRound(object $t, newFeedback $round, array $banners): FileTransfer
{
    foreach ($banners as $b) {
        $t->actingAs($t->staff)->post(route('previews.banner.backup', $b->id), ['file' => UploadedFile::fake()->image('b.jpg', 300, 250)]);
    }
    $slug = $t->actingAs($t->staff)->postJson(route('previews.delivery.deliver', $round->id), ['transfer_name' => 'T'])->assertOk()->json('slug');

    return FileTransfer::where('slug', $slug)->firstOrFail();
}

describe('round lifecycle', function () {
    it('locks delivery until the round is approved', function () {
        ['round' => $round] = deliveryRound($this);
        $round->update(['is_approved' => false, 'approved_at' => null]);

        $this->actingAs($this->staff)
            ->postJson(route('previews.delivery.deliver', $round->id), ['transfer_name' => 'T'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Waiting for client approval. Mark the round as approved first.');

        expect(FileTransfer::count())->toBe(0);
    });

    it('marks a round approved with a required note, and logs it', function () {
        ['round' => $round] = deliveryRound($this);
        $round->update(['is_approved' => false, 'approved_at' => null]);

        $this->actingAs($this->staff)->postJson(route('previews.round.mark-approved', $round->id), [])
            ->assertStatus(422)->assertJsonValidationErrors('note');

        $this->actingAs($this->staff)->postJson(route('previews.round.mark-approved', $round->id), ['note' => 'Approved by email, 2 Dec'])
            ->assertOk()
            ->assertJsonPath('is_approved', 1)
            ->assertJsonPath('approved_by', $this->staff->name)
            ->assertJsonPath('approval_note', 'Approved by email, 2 Dec')
            ->assertJsonPath('events.0.type', 'marked_approved');
    });

    it('withdraws an approval before delivery, not after', function () {
        ['round' => $round, 'banners' => $banners] = deliveryRound($this);

        $this->actingAs($this->staff)->postJson(route('previews.round.withdraw-approval', $round->id), ['note' => 'Client changed mind'])
            ->assertOk()->assertJsonPath('is_approved', 0)->assertJsonPath('events.0.type', 'withdrawn');

        $round->refresh()->update(['is_approved' => true]);
        deliverRound($this, $round, $banners);

        $this->actingAs($this->staff)->postJson(route('previews.round.withdraw-approval', $round->id))
            ->assertStatus(422);
    });

    it('replaces the project delivery and keeps the old link working', function () {
        ['round' => $r1, 'banners' => $banners, 'category' => $category] = deliveryRound($this);
        $old = deliverRound($this, $r1, $banners);

        // Round 3 = a copy of the same banners in a new round of the same project
        $r3 = newFeedback::create(['category_id' => $category->id, 'name' => 'Round 3', 'description' => 'x', 'is_approved' => true]);
        $set = \App\Models\newFeedbackSet::create(['feedback_id' => $r3->id, 'name' => null]);
        $ver = \App\Models\newVersion::create(['feedback_set_id' => $set->id, 'name' => null]);
        $b = $banners[0]->replicate();
        $b->version_id = $ver->id;
        $b->save();
        $new = deliverRound($this, $r3, [$b]);

        expect($category->fresh()->file_transfer_id)->toBe($new->id)
            ->and(FileTransfer::find($old->id))->not->toBeNull()
            ->and(is_dir(\App\Support\Media::path('Transfer Files/'.$old->slug)))->toBeTrue();

        $this->get(route('file-transfers-view', $old->slug))->assertOk();
        $this->actingAs($this->staff)->getJson(route('previews.round.status', $r1->id))
            ->assertJsonPath('replaced_by', 'Round 3');
    });

    it('withdraws a delivery: transfer gone, round still approved, project falls back', function () {
        ['round' => $r1, 'banners' => $banners, 'category' => $category] = deliveryRound($this);
        $first = deliverRound($this, $r1, $banners);

        $r3 = newFeedback::create(['category_id' => $category->id, 'name' => 'Round 3', 'description' => 'x', 'is_approved' => true]);
        $set = \App\Models\newFeedbackSet::create(['feedback_id' => $r3->id, 'name' => null]);
        $ver = \App\Models\newVersion::create(['feedback_set_id' => $set->id, 'name' => null]);
        $b = $banners[0]->replicate();
        $b->version_id = $ver->id;
        $b->save();
        $second = deliverRound($this, $r3, [$b]);

        $this->actingAs($this->staff)->postJson(route('previews.round.withdraw-delivery', $r3->id), [])
            ->assertStatus(422)->assertJsonValidationErrors('note');

        $this->actingAs($this->staff)->postJson(route('previews.round.withdraw-delivery', $r3->id), ['note' => 'Typo in 300x250'])
            ->assertOk()
            ->assertJsonPath('is_delivered', 0)
            ->assertJsonPath('is_approved', 1)
            ->assertJsonPath('events.0.type', 'delivery_withdrawn');

        expect(FileTransfer::find($second->id))->toBeNull()
            ->and(is_dir(\App\Support\Media::path('Transfer Files/'.$second->slug)))->toBeFalse()
            ->and($category->fresh()->file_transfer_id)->toBe($first->id);
    });

    it('offers viewers the files of the round they are looking at only', function () {
        ['round' => $r2, 'banners' => $banners, 'category' => $category, 'preview' => $preview] = deliveryRound($this);
        $transfer = deliverRound($this, $r2, $banners);
        $r3 = newFeedback::create(['category_id' => $category->id, 'name' => 'Round 3', 'description' => 'x']);

        $api = app(\App\Http\Controllers\newPreviewApiController::class);
        expect($api->previewPayload($preview->id, $category->id, $r2->id)['fileTransfer']['slug'])->toBe($transfer->slug)
            ->and($api->previewPayload($preview->id, $category->id, $r3->id)['fileTransfer'])->toBeNull();
    });
});


it('shows the delivered zips with their size and what is inside', function () {
    ['round' => $round, 'banners' => $banners] = deliveryRound($this);
    $transfer = deliverRound($this, $round, $banners);

    $this->get(route('file-transfers-view', $transfer->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('FileTransfers/View')
            ->where('fileTransfer.round', 'Round 2')
            ->where('fileTransfer.files.0.name', 'Talpa_-_Summer_Ending_Soon_25-26_Retail.zip')
            ->where('fileTransfer.files.0.size', fn ($size) => $size > 0)
            ->has('fileTransfer.files.0.contents', 6)
            ->where('previewUrl', fn ($url) => str_contains($url, '/previews/review/'))
            ->has('palette.primary'));
});

it('shows the delivered work as a contact sheet, with the journey', function () {
    ['round' => $round, 'banners' => $banners] = deliveryRound($this);
    $transfer = deliverRound($this, $round, $banners);

    $page = $this->get(route('file-transfers-view', $transfer->slug))->assertOk();
    $page->assertInertia(fn ($p) => $p
        ->has('fileTransfer.creatives', 5)
        ->where('fileTransfer.creatives.0.label', '300x250')
        ->where('fileTransfer.journey.round_count', 1)
        ->where('fileTransfer.journey.creatives', 5));

    // the tile picture: the banner's backup image, for anyone with the link
    $this->get(route('file-transfers-thumb', [$transfer->slug, 0]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('file-transfers-thumb', [$transfer->slug, 99]))->assertNotFound();
    $this->get(route('file-transfers-thumb', ['no-such-transfer', 0]))->assertNotFound();
});
