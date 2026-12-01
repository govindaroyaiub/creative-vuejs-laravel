<?php

declare(strict_types=1);

use App\Models\newCategory;
use App\Models\newFeedback;
use App\Models\newPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Public preview: project A (rounds 1, 2 — round 2 is the team's default) and project B. */
function viewerTree(): array
{
    $preview = newPreview::factory()->create(['requires_login' => false]);
    $a = newCategory::create(['preview_id' => $preview->id, 'name' => 'A', 'type' => 'banner', 'is_active' => true]);
    $b = newCategory::create(['preview_id' => $preview->id, 'name' => 'B', 'type' => 'banner', 'is_active' => false]);
    $r1 = newFeedback::create(['category_id' => $a->id, 'name' => 'R1', 'description' => '-', 'is_active' => false]);
    $r2 = newFeedback::create(['category_id' => $a->id, 'name' => 'R2', 'description' => '-', 'is_active' => true]);
    $rb = newFeedback::create(['category_id' => $b->id, 'name' => 'RB', 'description' => '-', 'is_active' => true]);

    return compact('preview', 'a', 'b', 'r1', 'r2', 'rb');
}

it('answers with the viewer\'s pick without storing it', function () {
    ['preview' => $p, 'a' => $a, 'b' => $b, 'r1' => $r1, 'r2' => $r2] = viewerTree();

    $json = $this->getJson("/preview/renderCategories/{$p->id}?project={$a->id}&round={$r1->id}")->assertOk()->json();

    expect($json['activeFeedback']['id'])->toBe($r1->id)
        ->and(collect($json['feedbacks'])->firstWhere('id', $r1->id)['is_active'])->toBe(1)
        ->and(collect($json['feedbacks'])->firstWhere('id', $r2->id)['is_active'])->toBe(0)
        // the team's default is untouched
        ->and($r2->fresh()->is_active)->toBeTruthy()
        ->and($r1->fresh()->is_active)->toBeFalsy();
});

it('falls back to the team default for a pick from another preview', function () {
    ['preview' => $p, 'a' => $a, 'r2' => $r2] = viewerTree();
    $other = viewerTree();

    $json = $this->getJson("/preview/renderCategories/{$p->id}?project={$other['b']->id}&round={$other['rb']->id}")->json();

    expect($json['activeCategory']['id'])->toBe($a->id)
        ->and($json['activeFeedback']['id'])->toBe($r2->id);
});

it('no longer writes when a legacy viewer posts a selection', function () {
    ['a' => $a, 'b' => $b, 'r1' => $r1, 'r2' => $r2] = viewerTree();

    $this->postJson("/preview/updateActiveCategory/{$b->id}")->assertOk()
        ->assertJsonPath('activeCategory.id', $b->id);
    $this->postJson("/preview/updateActiveFeedback/{$r1->id}")->assertOk()
        ->assertJsonPath('activeFeedback.id', $r1->id);

    expect($a->fresh()->is_active)->toBeTruthy()
        ->and($b->fresh()->is_active)->toBeFalsy()
        ->and($r2->fresh()->is_active)->toBeTruthy();
});

it('no longer lets a viewer change the preview theme', function () {
    ['preview' => $p] = viewerTree();
    $before = $p->color_palette_id;

    $this->post("/preview/{$p->id}/change/theme/1")->assertStatus(404);

    expect($p->fresh()->color_palette_id)->toBe($before);
});

it('opens the viewer on the project and round in the URL', function () {
    ['preview' => $p, 'b' => $b, 'rb' => $rb] = viewerTree();

    $this->get("/previews/show2/{$p->slug}?project={$b->id}&round={$rb->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('initialPayload.activeCategory.id', $b->id)
            ->where('initialPayload.activeFeedback.id', $rb->id));
});
