<?php

declare(strict_types=1);

use App\Models\FileTransfer;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Helpers/review.php';

/** Put a file under the media folder; it is removed after the test. */
function mediaFile(object $t, string $rel, string $body = 'x'): void
{
    File::ensureDirectoryExists(dirname(Media::path($rel)));
    File::put(Media::path($rel), $body);
    $t->made[] = $rel;
}

beforeEach(function () {
    $this->made = [];
    Cache::flush();
});

afterEach(function () {
    foreach ($this->made as $rel) {
        @unlink(Media::path($rel));
    }
});

it('serves a public preview\'s banner files to anyone, with noindex', function () {
    $t = reviewTree(); // banner path: uploads/banners/x/
    mediaFile($this, 'uploads/banners/x/index.html', '<html>ad</html>');

    $this->get('/uploads/banners/x/index.html')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('hides a login-required preview\'s files from strangers, not from users', function () {
    $t = reviewTree();
    $t['preview']->update(['requires_login' => true]);
    mediaFile($this, 'uploads/banners/x/index.html');

    $this->get('/uploads/banners/x/index.html')->assertNotFound();
    $this->actingAs(staffUser())->get('/uploads/banners/x/index.html')->assertOk();
});

it('refuses files that belong to nothing', function () {
    mediaFile($this, 'uploads/videos/stray.mp4');

    $this->get('/uploads/videos/stray.mp4')->assertNotFound();
});

it('refuses path tricks', function () {
    $this->get('/uploads/banners/../../../.env')->assertNotFound();
    $this->get('/uploads/banners/%2e%2e/%2e%2e/.env')->assertNotFound();
});

it('serves transfer files to anyone with the link', function () {
    $transfer = FileTransfer::factory()->create(['slug' => 'abc-123']);
    mediaFile($this, 'Transfer Files/abc-123/Talpa_All.zip', 'zip');

    $this->get('/Transfer Files/abc-123/Talpa_All.zip')->assertOk();
    $this->get('/Transfer Files/nope/Talpa_All.zip')->assertNotFound();
});

it('lets video players seek (range requests)', function () {
    $t = reviewTree();
    $t['banner']->update(['path' => 'uploads/banners/x/']);
    $video = \App\Models\newVideo::create([
        'version_id' => $t['banner']->version_id, 'name' => 'v', 'path' => 'uploads/videos/clip.mp4',
        'size_id' => \App\Models\VideoSize::create(['name' => '1920x1080', 'width' => 1920, 'height' => 1080])->id, 'position' => 1,
    ]);
    mediaFile($this, 'uploads/videos/clip.mp4', str_repeat('a', 1000));

    $this->get('/uploads/videos/clip.mp4', ['Range' => 'bytes=0-99'])
        ->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-99/1000');
});

it('keeps logos public: they are not behind the guard', function () {
    expect(Media::PREFIXES)->not->toContain('logos');
});

it('tells search engines to skip the preview pages too', function () {
    $t = reviewTree();

    foreach (["/previews/show2/{$t['preview']->slug}", "/previews/review/{$t['preview']->slug}"] as $url) {
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
});

it('sends banner stylesheets and scripts with the right type', function () {
    reviewTree();
    // CSS without a telltale start is what PHP's content sniffing calls "text/x-asm".
    mediaFile($this, 'uploads/banners/x/style.css', ".a{}\n#b { color: red }\n");
    mediaFile($this, 'uploads/banners/x/app.js', 'var a = 1;');

    $this->get('/uploads/banners/x/style.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
    $this->get('/uploads/banners/x/app.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
});

it('finds the banner when its folder sits deeper, files in sub-folders too', function () {
    $t = reviewTree();
    $t['banner']->update(['path' => 'uploads/banners/demo/r2_970x250/']);
    mediaFile($this, 'uploads/banners/demo/r2_970x250/index.html');
    mediaFile($this, 'uploads/banners/demo/r2_970x250/img/logo.png');

    $this->get('/uploads/banners/demo/r2_970x250/index.html')->assertOk();
    $this->get('/uploads/banners/demo/r2_970x250/img/logo.png')->assertOk();
});
