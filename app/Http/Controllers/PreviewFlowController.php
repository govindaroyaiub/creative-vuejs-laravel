<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ColorPalette;
use App\Models\newPreview;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * PROTOTYPE: /previews/flow/{slug}
 *
 * The preview as a flow: per project, the journey (Storyboard -> Round 1 ->
 * Round 2 ...) and, for each step, its Versions -> Sets -> creatives. One
 * payload with every round, so switching steps is instant and writes nothing
 * (unlike Show2, whose round / project clicks change `is_active` for all).
 */
class PreviewFlowController extends Controller
{
    public function __invoke(string $slug)
    {
        $preview = newPreview::where('slug', $slug)->firstOrFail();
        $preview->load([
            'categories.feedbacks.feedbackSets.versions.banners.size',
            'categories.feedbacks.feedbackSets.versions.gifs.size',
            'categories.feedbacks.feedbackSets.versions.videos.size',
            'categories.feedbacks.feedbackSets.versions.socials',
        ]);

        $palette = $preview->themePalette();

        return Inertia::render('Previews/Flow', [
            'preview' => ['id' => $preview->id, 'name' => $preview->name, 'slug' => $preview->slug],
            'client' => Client::select(['id', 'name', 'logo'])->find($preview->client_id),
            'accent' => $palette?->primary,
            'isPlanetNine' => optional(Client::find(Auth::user()?->client_id))->name === 'Planet Nine',
            'projects' => $preview->categories->sortBy('id')->values()->map(fn ($c) => $this->project($c))->all(),
        ]);
    }

    private function project($category): array
    {
        $rel = match ((string) $category->type) {
            'banner' => 'banners',
            'gif' => 'gifs',
            'video' => 'videos',
            'social' => 'socials',
            default => null,
        };

        // Journey order: the storyboard first (if any), then rounds as created.
        $rounds = $category->feedbacks->sortBy([['is_storyboard', 'desc'], ['id', 'asc']])->values();

        return [
            'id' => $category->id,
            'name' => $category->name,
            'type' => $category->type,
            'is_active' => (bool) $category->is_active,
            'steps' => $rounds->map(fn ($round) => [
                'id' => $round->id,
                'name' => $round->name,
                'is_storyboard' => (bool) $round->is_storyboard,
                'is_active' => (bool) $round->is_active,
                'is_approved' => (bool) $round->is_approved,
                'is_delivered' => (bool) $round->is_delivered,
                'created_at' => $round->created_at,
                'versions' => $round->feedbackSets->sortBy('id')->values()->map(fn ($version) => [
                    'id' => $version->id,
                    'name' => $version->name,
                    'sets' => $version->versions->sortBy('id')->values()->map(fn ($set) => [
                        'id' => $set->id,
                        'name' => $set->name,
                        'assets' => $rel
                            ? $set->{$rel}->sortBy('position')->values()->map(fn ($a) => $this->asset($a, $category->type))->all()
                            : [],
                    ])->all(),
                ])->all(),
            ])->all(),
        ];
    }

    /** One shape for every creative type. */
    private function asset($a, string $type): array
    {
        $w = $type === 'social' ? $a->width : $a->size?->width;
        $h = $type === 'social' ? $a->height : $a->size?->height;

        return [
            'id' => $a->id,
            'type' => $type,
            'name' => $a->name,
            'path' => $a->path,
            'width' => $w ? (int) $w : null,
            'height' => $h ? (int) $h : null,
            'size' => $w && $h ? ['width' => (int) $w, 'height' => (int) $h] : null,
            'file_size' => $a->file_size ?? null,
            'placement' => $a->placement ?? null,
            'companion_banner_path' => $a->companion_banner_path ?? null,
        ];
    }
}
