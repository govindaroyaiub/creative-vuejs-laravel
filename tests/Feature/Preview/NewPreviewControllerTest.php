<?php

declare(strict_types=1);

namespace Tests\Feature\Preview;

use App\Models\Client;
use App\Models\ColorPalette;
use App\Models\User;
use App\Models\newCategory;
use App\Models\newPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Rewritten against the real controller. The previous version posted to
 * `new-preview.store` / `new-preview.index` (the real names are
 * `previews-store` / `previews-index`) and assumed previews had
 * `title`/`description`/`file_path` columns and soft deletes.
 *
 * Access rules mirror AuthorizesPreviewAccess: Planet Nine staff see
 * everything, everyone else is scoped to their own client, plus any preview
 * whose `team_members` lists them.
 */
function planetNine(): User
{
    $client = Client::factory()->create(['name' => 'Planet Nine']);

    return User::factory()->admin()->create(['client_id' => $client->id]);
}

function clientStaff(Client $client): User
{
    return User::factory()->admin()->create(['client_id' => $client->id]);
}

/**
 * A preview whose searchable relations carry fixed, inert names.
 *
 * The index query matches the search term against the preview name, its
 * client's name AND its uploader's name. Leaving those to the factory means
 * faker can hand a decoy row a company like "Summers Ltd" or a person called
 * "Adam", which matches a search for "Summer" or "Ada" and makes an exact-count
 * assertion fail at random.
 */
function decoyPreview(string $name): newPreview
{
    return newPreview::factory()
        ->forClient(Client::factory()->create(['name' => 'Qqq Decoy Client']))
        ->uploadedBy(User::factory()->create(['name' => 'Qqq Decoy Uploader']))
        ->create(['name' => $name]);
}

describe('access control', function () {
    it('redirects guests to login', function () {
        $this->get(route('previews-index'))->assertRedirect(route('login'));
        $this->post(route('previews-store'))->assertRedirect(route('login'));
    });

    it('refuses a signed-in user with no permissions', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('previews-index'))
            ->assertStatus(403);
    });

    it('lets Planet Nine staff delete any preview', function () {
        $preview = newPreview::factory()->create();

        $this->actingAs(planetNine())
            ->delete(route('previews-delete', $preview->id))
            ->assertRedirect(route('previews-index'));

        expect(newPreview::find($preview->id))->toBeNull();
    });

    it('stops one client deleting another client\'s preview', function () {
        $preview = newPreview::factory()->create();
        $outsider = clientStaff(Client::factory()->create());

        $this->actingAs($outsider)
            ->delete(route('previews-delete', $preview->id))
            ->assertStatus(403);

        expect(newPreview::find($preview->id))->not->toBeNull();
    });

    it('lets a client act on its own preview', function () {
        $client = Client::factory()->create();
        $preview = newPreview::factory()->forClient($client)->create();

        $this->actingAs(clientStaff($client))
            ->delete(route('previews-delete', $preview->id))
            ->assertRedirect(route('previews-index'));

        expect(newPreview::find($preview->id))->toBeNull();
    });

    it('lets a listed team member act on a preview outside their client', function () {
        $member = clientStaff(Client::factory()->create());
        $preview = newPreview::factory()->withTeam([$member->id])->create();

        $this->actingAs($member)
            ->delete(route('previews-delete', $preview->id))
            ->assertRedirect(route('previews-index'));

        expect(newPreview::find($preview->id))->toBeNull();
    });
});

describe('listing', function () {
    it('shows Planet Nine staff every preview, newest first', function () {
        newPreview::factory()->create(['name' => 'Older', 'created_at' => now()->subDay()]);
        newPreview::factory()->create(['name' => 'Newer', 'created_at' => now()]);

        $this->actingAs(planetNine())
            ->get(route('previews-index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('Previews/Index')
                ->where('previews.data.0.name', 'Newer')
                ->where('previews.data.1.name', 'Older'));
    });

    it('scopes a client to its own previews', function () {
        $client = Client::factory()->create();
        newPreview::factory()->forClient($client)->create(['name' => 'Mine']);
        newPreview::factory()->create(['name' => 'Theirs']);

        $this->actingAs(clientStaff($client))
            ->get(route('previews-index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->count('previews.data', 1)
                ->where('previews.data.0.name', 'Mine'));
    });

    it('does not crash for a user with no client at all', function () {
        // client_id is nullable and deleting a client nulls it.
        newPreview::factory()->create();

        $this->actingAs(User::factory()->admin()->create(['client_id' => null]))
            ->get(route('previews-index'))
            ->assertStatus(200);
    });

    it('searches by preview name', function () {
        decoyPreview('Summer Sale');
        decoyPreview('Winter Sale');

        $this->actingAs(planetNine())
            ->get(route('previews-index', ['search' => 'Summer']))
            ->assertInertia(fn ($page) => $page->count('previews.data', 1)
                ->where('previews.data.0.name', 'Summer Sale'));
    });

    it('searches by client name', function () {
        $nike = Client::factory()->create(['name' => 'Nike']);
        newPreview::factory()->forClient($nike)
            ->uploadedBy(User::factory()->create(['name' => 'Qqq Decoy Uploader']))
            ->create(['name' => 'Boots']);
        decoyPreview('Something Else');

        $this->actingAs(planetNine())
            ->get(route('previews-index', ['search' => 'Nike']))
            ->assertInertia(fn ($page) => $page->count('previews.data', 1)
                ->where('previews.data.0.name', 'Boots'));
    });

    it('searches by uploader name', function () {
        $uploader = User::factory()->create(['name' => 'Ada Lovelace']);
        newPreview::factory()->uploadedBy($uploader)
            ->forClient(Client::factory()->create(['name' => 'Qqq Decoy Client']))
            ->create(['name' => 'Hers']);
        decoyPreview('Someone Else\'s');

        $this->actingAs(planetNine())
            ->get(route('previews-index', ['search' => 'Ada']))
            ->assertInertia(fn ($page) => $page->count('previews.data', 1)
                ->where('previews.data.0.name', 'Hers'));
    });

    it('searches by a written-out date', function () {
        // Exercises the driver-aware date expression in SqlDate.
        newPreview::factory()->create(['created_at' => '2026-08-07 12:00:00']);
        newPreview::factory()->create(['created_at' => '2024-03-03 12:00:00']);

        $this->actingAs(planetNine())
            ->get(route('previews-index', ['search' => 'August 2026']))
            ->assertInertia(fn ($page) => $page->count('previews.data', 1));
    });

    it('filters by a date range', function () {
        newPreview::factory()->create(['name' => 'In range', 'created_at' => '2026-06-15 12:00:00']);
        newPreview::factory()->create(['name' => 'Too early', 'created_at' => '2026-01-01 12:00:00']);

        $this->actingAs(planetNine())
            ->get(route('previews-index', ['from_date' => '2026-06-01', 'to_date' => '2026-06-30']))
            ->assertInertia(fn ($page) => $page->count('previews.data', 1)
                ->where('previews.data.0.name', 'In range'));
    });

    it('filters by uploader', function () {
        $uploader = User::factory()->create();
        newPreview::factory()->uploadedBy($uploader)->create(['name' => 'Theirs']);
        newPreview::factory()->create(['name' => 'Not theirs']);

        $this->actingAs(planetNine())
            ->get(route('previews-index', ['uploader_id' => $uploader->id]))
            ->assertInertia(fn ($page) => $page->count('previews.data', 1)
                ->where('previews.data.0.name', 'Theirs'));
    });

    it('resolves team member ids into names for the page', function () {
        $member = User::factory()->create(['name' => 'Grace Hopper']);
        newPreview::factory()->withTeam([$member->id])->create();

        $this->actingAs(planetNine())
            ->get(route('previews-index'))
            ->assertInertia(fn ($page) => $page->where('previews.data.0.team_users.0.name', 'Grace Hopper'));
    });

    it('paginates ten per page in table view', function () {
        newPreview::factory(12)->create();

        $this->actingAs(planetNine())
            ->get(route('previews-index', ['view' => 'table']))
            ->assertInertia(fn ($page) => $page->count('previews.data', 10)
                ->where('previews.total', 12));
    });
});

describe('creating', function () {
    it('creates a preview owned by the signed-in uploader', function () {
        $user = planetNine();
        $client = Client::factory()->create();
        $palette = ColorPalette::factory()->create();
        $member = User::factory()->create();

        $this->actingAs($user)
            ->post(route('previews-store'), [
                'name' => 'Summer Sale 2026',
                'client_id' => $client->id,
                'header_logo_id' => $client->id,
                'color_palette_id' => $palette->id,
                'requires_login' => false,
                'show_planetnine_logo' => true,
                'show_sidebar_logo' => true,
                'show_footer' => true,
                'team_ids' => [$member->id],
            ])
            ->assertSessionHas('success');

        $preview = newPreview::sole();

        expect($preview->name)->toBe('Summer Sale 2026');
        expect($preview->client_id)->toBe($client->id);
        expect($preview->uploader_id)->toBe($user->id);
        expect($preview->team_members)->toBe([$member->id]);
        expect($preview->slug)->toMatch('/^[0-9a-f]{8}-/');
    });

    it('redirects to the asset editor for the new preview', function () {
        $client = Client::factory()->create();
        $palette = ColorPalette::factory()->create();

        $this->actingAs(planetNine())
            ->post(route('previews-store'), [
                'name' => 'Fresh',
                'client_id' => $client->id,
                'header_logo_id' => $client->id,
                'color_palette_id' => $palette->id,
                'team_ids' => [User::factory()->create()->id],
            ])
            ->assertRedirect(route('previews.update.all', newPreview::sole()->id));
    });

    it('defaults the display toggles when they are not sent', function () {
        // The toggles are optional in the validator but their columns are NOT
        // NULL, so omitting them used to 500 on insert.
        $client = Client::factory()->create();

        $this->actingAs(planetNine())
            ->post(route('previews-store'), [
                'name' => 'No toggles',
                'client_id' => $client->id,
                'header_logo_id' => $client->id,
                'color_palette_id' => ColorPalette::factory()->create()->id,
                'team_ids' => [User::factory()->create()->id],
            ])
            ->assertSessionHas('success');

        $preview = newPreview::sole();

        expect($preview->requires_login)->toBeFalsy();
        expect($preview->show_planetnine_logo)->toBeTruthy();
        expect($preview->show_sidebar_logo)->toBeTruthy();
        expect($preview->show_footer)->toBeTruthy();
    });

    it('persists show_footer when it is switched off', function () {
        $client = Client::factory()->create();

        $this->actingAs(planetNine())
            ->post(route('previews-store'), [
                'name' => 'Footerless',
                'client_id' => $client->id,
                'header_logo_id' => $client->id,
                'color_palette_id' => ColorPalette::factory()->create()->id,
                'show_footer' => false,
                'team_ids' => [User::factory()->create()->id],
            ]);

        expect(newPreview::sole()->show_footer)->toBeFalsy();
    });

    it('requires a name, client, header logo, palette and team', function () {
        $this->actingAs(planetNine())
            ->post(route('previews-store'), [])
            ->assertSessionHasErrors([
                'name', 'client_id', 'header_logo_id', 'color_palette_id', 'team_ids',
            ]);

        expect(newPreview::count())->toBe(0);
    });

    it('rejects ids that do not exist', function () {
        $this->actingAs(planetNine())
            ->post(route('previews-store'), [
                'name' => 'Bad refs',
                'client_id' => 99999,
                'header_logo_id' => 99999,
                'color_palette_id' => 99999,
                'team_ids' => [99999],
            ])
            ->assertSessionHasErrors([
                'client_id', 'header_logo_id', 'color_palette_id', 'team_ids.0',
            ]);

        expect(newPreview::count())->toBe(0);
    });
});

describe('public viewing', function () {
    it('shows a preview by slug', function () {
        $preview = newPreview::factory()->create();

        $this->get(route('previews-show', $preview->slug))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('Previews/Show'));
    });

    it('asks for a login when the preview requires one', function () {
        $preview = newPreview::factory()->requiringLogin()->create();

        $this->get(route('previews-show', $preview->slug))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('Previews/Login')
                ->where('preview_id', $preview->id));
    });

    it('lets a signed-in visitor past the login gate', function () {
        $preview = newPreview::factory()->requiringLogin()->create();

        $this->actingAs(planetNine())
            ->get(route('previews-show', $preview->slug))
            ->assertInertia(fn ($page) => $page->component('Previews/Show'));
    });

    it('404s an unknown slug', function () {
        $this->get(route('previews-show', 'not-a-real-slug'))->assertStatus(404);
    });
});

describe('deleting', function () {
    it('cascades categories away with the preview', function () {
        $preview = newPreview::factory()->create();
        $category = newCategory::create([
            'preview_id' => $preview->id, 'name' => 'Banners', 'type' => 'banner',
        ]);

        $this->actingAs(planetNine())
            ->delete(route('previews-delete', $preview->id))
            ->assertRedirect(route('previews-index'))
            ->assertSessionHas('success');

        expect(newPreview::find($preview->id))->toBeNull();
        expect(newCategory::find($category->id))->toBeNull();
    });

    it('404s deleting a preview that is already gone', function () {
        $this->actingAs(planetNine())
            ->delete(route('previews-delete', 99999))
            ->assertStatus(404);
    });
});

describe('bulk edit validation messages', function () {
    /** A payload that is valid except for the branch under test. */
    function bulkPayload(array $setOverrides = []): array
    {
        return [
            'categories' => [[
                'name' => 'Banners',
                'type' => 'banner',
                'feedbacks' => [[
                    'name' => 'Round 1',
                    'description' => 'First pass',
                    'feedback_sets' => [array_merge(['name' => 'Concept A'], $setOverrides)],
                ]],
            ]],
        ];
    }

    it('names the empty version in the editor\'s own words', function () {
        $preview = newPreview::factory()->create();

        // A feedback_set with no versions — what the UI calls a version with no
        // set. An empty array appends nothing to FormData, so the key is simply
        // absent, which is exactly what the editor sends.
        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $preview->id), bulkPayload() + ['preview_id' => $preview->id])
            ->assertSessionHasErrors([
                'categories.0.feedbacks.0.feedback_sets.0.versions' => 'Every version needs at least one set.',
            ]);
    });

    it('names an empty revision round', function () {
        $preview = newPreview::factory()->create();
        $payload = bulkPayload();
        $payload['categories'][0]['feedbacks'][0]['feedback_sets'] = [];

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $preview->id), $payload + ['preview_id' => $preview->id])
            ->assertSessionHasErrors([
                'categories.0.feedbacks.0.feedback_sets' => 'Every revision round needs at least one version.',
            ]);
    });

    it('names an empty project', function () {
        $preview = newPreview::factory()->create();
        $payload = bulkPayload();
        $payload['categories'][0]['feedbacks'] = [];

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $preview->id), $payload + ['preview_id' => $preview->id])
            ->assertSessionHasErrors([
                'categories.0.feedbacks' => 'Every project needs at least one revision round.',
            ]);
    });

    it('never leaks a raw field path into the message', function () {
        $preview = newPreview::factory()->create();

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $preview->id), bulkPayload() + ['preview_id' => $preview->id]);

        $messages = session('errors')->all();

        expect($messages)->not->toBeEmpty();
        foreach ($messages as $message) {
            expect($message)->not->toContain('categories.0');
        }
    });
});

describe('rearranging banners', function () {
    /** Build preview → category → round → set → version → 2 banners. */
    function bannerTree(): array
    {
        $preview = newPreview::factory()->create();
        $category = newCategory::create([
            'preview_id' => $preview->id, 'name' => 'Banner', 'type' => 'banner', 'is_active' => true,
        ]);
        $feedback = \App\Models\newFeedback::create([
            'category_id' => $category->id, 'name' => 'Round 1', 'description' => 'First pass', 'is_active' => true,
        ]);
        $set = \App\Models\newFeedbackSet::create(['feedback_id' => $feedback->id, 'name' => null]);
        $version = \App\Models\newVersion::create(['feedback_set_id' => $set->id, 'name' => null]);
        $size = \App\Models\BannerSize::create(['width' => 300, 'height' => 250]);

        $banners = collect(['A', 'B'])->map(fn ($n, $i) => \App\Models\newBanner::create([
            'version_id' => $version->id,
            'name' => "Banner {$n}",
            'path' => "uploads/banners/banner-{$n}/",
            'size_id' => $size->id,
            'file_size' => '10 KB',
            'position' => $i + 1,
        ]));

        return compact('preview', 'category', 'feedback', 'set', 'version', 'size', 'banners');
    }

    it('reorders banners without a lazy-loading violation', function () {
        // Regression: the activity-log hook reads `preview_name` during the
        // `updated` event. It used to walk version → feedbackset → feedback →
        // category → preview, none of which bulkEdit loads, and lazy loading is
        // disabled outside production — so this 500'd. Only reordering triggered
        // it, because Eloquent skips `updated` when nothing is dirty.
        ['preview' => $preview, 'category' => $category, 'feedback' => $feedback,
         'set' => $set, 'version' => $version, 'size' => $size, 'banners' => $banners] = bannerTree();

        $payload = [
            'preview_id' => $preview->id,
            'categories' => [[
                'id' => $category->id,
                'name' => $category->name,
                'type' => 'banner',
                'feedbacks' => [[
                    'id' => $feedback->id,
                    'name' => $feedback->name,
                    'description' => $feedback->description,
                    'feedback_sets' => [[
                        'id' => $set->id,
                        'name' => '',
                        'versions' => [[
                            'id' => $version->id,
                            'name' => '',
                            // Swapped positions — this is the rearrange.
                            'banners' => [
                                ['id' => $banners[0]->id, 'name' => $banners[0]->name, 'size_id' => $size->id, 'position' => 2],
                                ['id' => $banners[1]->id, 'name' => $banners[1]->name, 'size_id' => $size->id, 'position' => 1],
                            ],
                        ]],
                    ]],
                ]],
            ]],
        ];

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $preview->id), $payload)
            ->assertSessionHasNoErrors();

        expect($banners[0]->fresh()->position)->toBe(2);
        expect($banners[1]->fresh()->position)->toBe(1);
    });

    it('keeps the preview name in the activity log name', function () {
        ['preview' => $preview, 'banners' => $banners] = $tree = bannerTree();
        $preview->update(['name' => 'Summer Sale']);

        // Same shape as above, just reordering.
        $this->actingAs(planetNine())->post(route('previews.bulkEdit', $preview->id), [
            'preview_id' => $preview->id,
            'categories' => [[
                'id' => $tree['category']->id, 'name' => 'Banner', 'type' => 'banner',
                'feedbacks' => [[
                    'id' => $tree['feedback']->id, 'name' => 'Round 1', 'description' => 'First pass',
                    'feedback_sets' => [[
                        'id' => $tree['set']->id, 'name' => '',
                        'versions' => [[
                            'id' => $tree['version']->id, 'name' => '',
                            'banners' => [
                                ['id' => $banners[0]->id, 'name' => 'Banner A', 'size_id' => $tree['size']->id, 'position' => 2],
                            ],
                        ]],
                    ]],
                ]],
            ]],
        ])->assertSessionHasNoErrors();

        $logNames = \Spatie\Activitylog\Models\Activity::pluck('log_name')->unique();

        expect($logNames->contains(fn ($n) => str_contains((string) $n, 'Summer Sale')))->toBeTrue();
    });
});

describe('show2 asset tree', function () {
    it('sends the active round as one nested tree with sizes, in position order', function () {
        ['preview' => $preview, 'set' => $set, 'version' => $version] = bannerTree();
        $second = \App\Models\newVersion::create(['feedback_set_id' => $set->id, 'name' => 'Set 2']);

        $tree = $this->getJson("/preview/renderCategories/{$preview->id}")
            ->assertOk()
            ->json('assetTree');

        expect($tree)->toHaveCount(1)
            ->and($tree[0]['id'])->toBe($set->id)
            ->and(array_column($tree[0]['versions'], 'id'))->toBe([$version->id, $second->id])
            ->and(array_column($tree[0]['versions'][0]['assets'], 'name'))->toBe(['Banner A', 'Banner B'])
            ->and($tree[0]['versions'][0]['assets'][0]['size'])->toMatchArray(['width' => 300, 'height' => 250])
            ->and($tree[0]['versions'][1]['assets'])->toBe([]);
    });

    it('renders the page with the tree already in its props', function () {
        ['preview' => $preview] = bannerTree();

        $this->get("/previews/show2/{$preview->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Previews/Show2', false)
                ->has('initialPayload.assetTree.0.versions.0.assets', 2));
    });

    it('returns an empty tree for a preview with no categories', function () {
        $preview = newPreview::factory()->create();

        $this->getJson("/preview/renderCategories/{$preview->id}")
            ->assertOk()
            ->assertJsonPath('assetTree', []);
    });
});

describe('review prototype (demo)', function () {
    it('opens a public preview for anyone, like Show2', function () {
        ['preview' => $preview] = bannerTree();
        $preview->update(['requires_login' => false]);

        $this->get("/previews/review/{$preview->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Previews/Review', false)->where('viewer', null));
    });

    it('asks for login on a login-required preview', function () {
        ['preview' => $preview] = bannerTree();
        $preview->update(['requires_login' => true]);

        $this->get("/previews/review/{$preview->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Previews/Login', false));
    });

    it('renders the Show2 props plus every round as history for staff', function () {
        ['preview' => $preview, 'category' => $category] = bannerTree();

        $this->actingAs(planetNine())
            ->get("/previews/review/{$preview->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Previews/Review', false)
                ->has('initialPayload.assetTree.0.versions.0.assets', 2)
                ->has("history.{$category->id}.0.sets.0.versions.0.assets", 2));
    });
});

describe('deleting part of the tree', function () {
    // Regression: lazy loading is disabled outside production, and Eloquent only
    // enforces it once a model came from a collection of two or more. A Version
    // (new_feedback_sets) with two Sets therefore 500'd on `$version->banners`
    // and nothing was deleted.
    function twoSetTree(): array
    {
        $tree = bannerTree();
        $second = \App\Models\newVersion::create(['feedback_set_id' => $tree['set']->id, 'name' => 'Set 2']);
        \App\Models\newBanner::create([
            'version_id' => $second->id, 'name' => 'Banner C', 'path' => 'uploads/banners/banner-C/',
            'size_id' => $tree['size']->id, 'file_size' => '10 KB', 'position' => 1,
        ]);

        return $tree + ['second' => $second];
    }

    it('deletes a Version with several Sets', function () {
        ['set' => $set, 'version' => $version, 'second' => $second] = twoSetTree();

        $this->actingAs(planetNine())->delete("/previews/feedbackSet/delete/{$set->id}");

        expect(\App\Models\newFeedbackSet::find($set->id))->toBeNull()
            ->and(\App\Models\newVersion::whereIn('id', [$version->id, $second->id])->count())->toBe(0)
            ->and(\App\Models\newBanner::count())->toBe(0);
    });

    it('deletes a Round with several Sets', function () {
        ['feedback' => $feedback] = twoSetTree();
        \App\Models\newFeedbackSet::create(['feedback_id' => $feedback->id, 'name' => 'Version B']);

        $this->actingAs(planetNine())->delete("/previews/feedback/delete/{$feedback->id}");

        expect(\App\Models\newFeedback::find($feedback->id))->toBeNull()
            ->and(\App\Models\newBanner::count())->toBe(0);
    });

    it('deletes a Project with several Rounds', function () {
        ['category' => $category] = twoSetTree();
        \App\Models\newFeedback::create([
            'category_id' => $category->id, 'name' => 'Round 2', 'description' => 'Second pass', 'is_active' => false,
        ]);

        $this->actingAs(planetNine())->delete(route('previews.category.delete', $category->id));

        expect(newCategory::find($category->id))->toBeNull()
            ->and(\App\Models\newBanner::count())->toBe(0);
    });
});

describe('video frame (placement)', function () {
    /** One existing video in a fresh preview, plus a bulkEdit payload builder for it. */
    function videoTree(): array
    {
        $preview = newPreview::factory()->create();
        $category = newCategory::create(['preview_id' => $preview->id, 'name' => 'Video', 'type' => 'video', 'is_active' => true]);
        $feedback = \App\Models\newFeedback::create(['category_id' => $category->id, 'name' => 'Round 1', 'description' => 'First pass', 'is_active' => true]);
        $set = \App\Models\newFeedbackSet::create(['feedback_id' => $feedback->id, 'name' => null]);
        $version = \App\Models\newVersion::create(['feedback_set_id' => $set->id, 'name' => null]);
        $size = \App\Models\VideoSize::create(['name' => '1080x2536', 'width' => 1080, 'height' => 2536]);
        $video = \App\Models\newVideo::create([
            'version_id' => $version->id, 'name' => 'Clip', 'path' => 'uploads/videos/clip.mp4',
            'size_id' => $size->id, 'position' => 1,
        ]);

        $payload = fn (array $videoFields) => [
            'preview_id' => $preview->id,
            'categories' => [[
                'id' => $category->id, 'name' => 'Video', 'type' => 'video',
                'feedbacks' => [[
                    'id' => $feedback->id, 'name' => 'Round 1', 'description' => 'First pass',
                    'feedback_sets' => [[
                        'id' => $set->id, 'name' => '',
                        'versions' => [[
                            'id' => $version->id, 'name' => '',
                            'videos' => [['id' => $video->id, 'size_id' => $size->id, 'position' => 1] + $videoFields],
                        ]],
                    ]],
                ]],
            ]],
        ];

        return compact('preview', 'video', 'payload');
    }

    it('saves the chosen frame and clears it back to auto', function () {
        ['preview' => $preview, 'video' => $video, 'payload' => $payload] = videoTree();
        $staff = planetNine();

        $this->actingAs($staff)->post(route('previews.bulkEdit', $preview->id), $payload(['placement' => 'story']))
            ->assertSessionHasNoErrors();
        expect($video->fresh()->placement)->toBe('story');

        $this->actingAs($staff)->post(route('previews.bulkEdit', $preview->id), $payload(['placement' => '']))
            ->assertSessionHasNoErrors();
        expect($video->fresh()->placement)->toBeNull();
    });

    it('keeps the frame when the payload leaves it out', function () {
        ['preview' => $preview, 'video' => $video, 'payload' => $payload] = videoTree();
        $video->update(['placement' => 'feed']);

        $this->actingAs(planetNine())->post(route('previews.bulkEdit', $preview->id), $payload([]))
            ->assertSessionHasNoErrors();

        expect($video->fresh()->placement)->toBe('feed');
    });

    it('rejects an unknown frame', function () {
        ['preview' => $preview, 'video' => $video, 'payload' => $payload] = videoTree();

        $this->actingAs(planetNine())->post(route('previews.bulkEdit', $preview->id), $payload(['placement' => 'billboard']))
            ->assertSessionHasErrors();

        expect($video->fresh()->placement)->toBeNull();
    });
});

describe('social frame (placement)', function () {
    it('saves, clears and validates the frame of a social image', function () {
        $preview = newPreview::factory()->create();
        $category = newCategory::create(['preview_id' => $preview->id, 'name' => 'Social', 'type' => 'social', 'is_active' => true]);
        $feedback = \App\Models\newFeedback::create(['category_id' => $category->id, 'name' => 'Round 1', 'description' => 'First pass', 'is_active' => true]);
        $set = \App\Models\newFeedbackSet::create(['feedback_id' => $feedback->id, 'name' => null]);
        $version = \App\Models\newVersion::create(['feedback_set_id' => $set->id, 'name' => null]);
        $social = \App\Models\newSocial::create(['version_id' => $version->id, 'name' => 'Post', 'path' => 'uploads/socials/x.jpg', 'position' => 1]);

        $send = fn (array $fields) => $this->actingAs(planetNine())->post(route('previews.bulkEdit', $preview->id), [
            'preview_id' => $preview->id,
            'categories' => [[
                'id' => $category->id, 'name' => 'Social', 'type' => 'social',
                'feedbacks' => [[
                    'id' => $feedback->id, 'name' => 'Round 1', 'description' => 'First pass',
                    'feedback_sets' => [[
                        'id' => $set->id, 'name' => '',
                        'versions' => [[
                            'id' => $version->id, 'name' => '',
                            'socials' => [['id' => $social->id, 'name' => 'Post', 'position' => 1] + $fields],
                        ]],
                    ]],
                ]],
            ]],
        ]);

        $send(['placement' => 'pin'])->assertSessionHasNoErrors();
        expect($social->fresh()->placement)->toBe('pin');

        $send([])->assertSessionHasNoErrors();
        expect($social->fresh()->placement)->toBe('pin');

        $send(['placement' => ''])->assertSessionHasNoErrors();
        expect($social->fresh()->placement)->toBeNull();

        $send(['placement' => 'billboard'])->assertSessionHasErrors();
    });
});

describe('flow prototype', function () {
    it('sends guests to the login page', function () {
        ['preview' => $preview] = bannerTree();

        $this->get("/previews/flow/{$preview->slug}")->assertRedirect('/login');
    });

    it('sends every round, storyboard first, and writes nothing', function () {
        ['preview' => $preview, 'category' => $category, 'feedback' => $round1] = bannerTree();
        $round2 = \App\Models\newFeedback::create([
            'category_id' => $category->id, 'name' => 'Round 2', 'description' => 'Second pass', 'is_active' => false,
        ]);
        $board = \App\Models\newFeedback::create([
            'category_id' => $category->id, 'name' => 'Storyboard', 'description' => 'Concept', 'is_storyboard' => true,
        ]);

        $this->actingAs(planetNine())
            ->get("/previews/flow/{$preview->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Previews/Flow', false)
                ->where('projects.0.steps.0.id', $board->id)
                ->where('projects.0.steps.0.is_storyboard', true)
                ->where('projects.0.steps.1.id', $round1->id)
                ->where('projects.0.steps.2.id', $round2->id)
                ->has('projects.0.steps.1.versions.0.sets.0.assets', 2)
                ->where('projects.0.steps.1.versions.0.sets.0.assets.0.width', 300));

        expect($round1->fresh()->is_active)->toBeTruthy()
            ->and($round2->fresh()->is_active)->toBeFalsy();
    });
});

describe('bulk edit ownership', function () {
    /** A banner payload for one tree, built from its rows. */
    function treePayload(array $t, array $overrides = []): array
    {
        return [
            'preview_id' => $t['preview']->id,
            'categories' => [[
                'id' => $overrides['category'] ?? $t['category']->id, 'name' => 'Banner', 'type' => 'banner',
                'feedbacks' => [[
                    'id' => $overrides['feedback'] ?? $t['feedback']->id, 'name' => 'Round 1', 'description' => 'First pass',
                    'feedback_sets' => [[
                        'id' => $overrides['set'] ?? $t['set']->id, 'name' => '',
                        'versions' => [[
                            'id' => $overrides['version'] ?? $t['version']->id, 'name' => '',
                            'banners' => $overrides['banners'] ?? [],
                        ]],
                    ]],
                ]],
            ]],
        ];
    }

    it('refuses a round from another preview and changes nothing', function () {
        $mine = bannerTree();
        $theirs = bannerTree();

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $mine['preview']->id), treePayload($mine, [
                'feedback' => $theirs['feedback']->id,
                'set' => $theirs['set']->id,
                'version' => $theirs['version']->id,
            ]))
            ->assertSessionHasErrors('categories');

        // Their banners would have been deleted (absent from the payload).
        expect(\App\Models\newBanner::where('version_id', $theirs['version']->id)->count())->toBe(2)
            ->and($theirs['feedback']->fresh()->name)->toBe('Round 1')
            ->and(\App\Models\newBanner::where('version_id', $mine['version']->id)->count())->toBe(2);
    });

    it('refuses a version moved under another set of the same preview', function () {
        $t = bannerTree();
        $otherSet = \App\Models\newFeedbackSet::create(['feedback_id' => $t['feedback']->id, 'name' => 'B']);

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $t['preview']->id), treePayload($t, ['set' => $otherSet->id]))
            ->assertSessionHasErrors('categories');

        expect(\App\Models\newBanner::where('version_id', $t['version']->id)->count())->toBe(2);
    });

    it('refuses an id that does not exist', function () {
        $t = bannerTree();

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $t['preview']->id), treePayload($t, ['category' => 999999]))
            ->assertSessionHasErrors('categories');
    });

    it('still saves a normal edit of its own tree', function () {
        $t = bannerTree();
        $b = $t['banners'];

        $this->actingAs(planetNine())
            ->post(route('previews.bulkEdit', $t['preview']->id), treePayload($t, ['banners' => [
                ['id' => $b[0]->id, 'name' => 'Banner A', 'size_id' => $t['size']->id, 'position' => 1],
                ['id' => $b[1]->id, 'name' => 'Banner B', 'size_id' => $t['size']->id, 'position' => 2],
            ]]))
            ->assertSessionHasNoErrors();

        expect(\App\Models\newBanner::where('version_id', $t['version']->id)->count())->toBe(2);
    });
});

describe('history panel', function () {
    it('sends names for the ids in the log rows', function () {
        $staff = planetNine();
        $anna = User::factory()->create(['name' => 'Anna']);
        $preview = newPreview::factory()->create(['team_members' => [$staff->id]]);
        $preview->update(['team_members' => [$staff->id, $anna->id]]);

        $json = $this->actingAs($staff)->getJson("/previews/{$preview->id}/activity")->assertOk()->json();

        expect($json['data'])->not->toBeEmpty()
            ->and($json['lookups']['users'][$anna->id] ?? null)->toBe('Anna')
            ->and($json['lookups']['clients'][$preview->client_id] ?? null)->not->toBeNull();
    });
});
