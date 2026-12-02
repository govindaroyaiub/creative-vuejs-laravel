<?php

namespace App\Http\Controllers;

use App\Models\newPreview;
use Illuminate\Http\Request;
use ZipArchive;
use Inertia\Inertia;
use getID3;
use App\Models\Client;
use App\Models\User;
use App\Models\BannerSize;
use App\Models\newCategory;
use App\Models\newFeedback;
use App\Models\newFeedbackSet;
use App\Models\newVersion;
use App\Models\newBanner;
use App\Models\ColorPalette;
use App\Models\FileTransfer;
use App\Models\VideoSize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use App\Models\newVideo;
use App\Models\newGif;
use App\Models\newSocial;
use Illuminate\Validation\Rule;

class newPreviewApiController extends Controller
{
    /**
     * Gate every preview-tree API behind the preview's own
     * `requires_login` flag — the same check the show/show2 pages
     * perform at render time. Without this, any unauthenticated
     * caller could pull the full preview content of a login-gated
     * preview by guessing its numeric id, completely bypassing the
     * UUID slug + auth gate on the page route.
     *
     * Returns the preview model on success; aborts 403 on miss.
     */
    /**
     * The payload Show2 expects, tolerant of a partly-built preview.
     *
     * Three flatten steps used to run unguarded:
     *
     *     $activeCategory = $categories->where('is_active', 1)->first();
     *     $feedbacks      = $activeCategory->feedbacks;          // null deref
     *     $activeFeedback = $feedbacks->where('is_active', 1)->first();
     *     $feedbackSets   = $activeFeedback->feedbackSets;       // null deref
     *
     * Every one of those states is reachable and legitimate: a preview starts
     * life with no categories at all (and Show2 calls renderCategories on
     * mount), a category can exist before its first revision round, and the
     * active flag can be absent. Each 500'd the viewer with
     * "Attempt to read property ... on null".
     *
     * Returning empty collections lets the page render its own empty states,
     * which it already has.
     */
    public function previewPayload(int $previewId, ?int $categoryId = null, ?int $feedbackId = null): array
    {
        $preview = newPreview::with([
            'categories.feedbacks.feedbackSets.versions'
        ])->findOrFail($previewId);

        // The viewer's own pick (from the URL) when it belongs to this preview,
        // else the default the team set in Update2 (`is_active`). The pick is
        // never written back: one viewer clicking a round must not change what
        // everyone else opens on.
        $categories = $preview->categories;
        $activeCategory = ($categoryId ? $categories->firstWhere('id', $categoryId) : null)
            ?? $categories->firstWhere('is_active', 1)
            ?? $categories->first();
        $feedbacks = $activeCategory?->feedbacks ?? collect();
        $activeFeedback = ($feedbackId ? $feedbacks->firstWhere('id', $feedbackId) : null)
            ?? $feedbacks->firstWhere('is_active', 1)
            ?? $feedbacks->last();
        $feedbackSets = $activeFeedback?->feedbackSets ?? collect();

        // The viewer pages read `is_active` off these lists to highlight the
        // selection, so mark it here, in this response only.
        foreach ($categories as $c) {
            $c->setAttribute('is_active', (int) ($c->id === $activeCategory?->id));
        }
        foreach ($feedbacks as $f) {
            $f->setAttribute('is_active', (int) ($f->id === $activeFeedback?->id));
        }

        return [
            'preview' => $preview,
            'categories' => $categories,
            'feedbacks' => $feedbacks,
            'feedbackSets' => $feedbackSets,
            'activeCategory' => $activeCategory,
            'activeFeedback' => $activeFeedback,
            'versions' => $feedbackSets->flatMap->versions,
            // Only when the round being viewed is delivered: its own transfer
            // (an older round keeps showing the files it was delivered with).
            'fileTransfer' => $activeFeedback
                ? app(\App\Services\RoundLifecycle::class)->transferFor($activeFeedback)?->only(['id', 'slug', 'name'])
                : null,
            'assetTree' => $this->assetTree($feedbackSets, $activeCategory?->type),
        ];
    }

    /**
     * The active round as one nested list: set -> versions -> assets.
     *
     * Show2 used to fetch this one request per set and one per version, so it
     * could not know how many assets were coming, or their sizes, until every
     * request had finished. With the whole tree in one response, each card can
     * reserve its exact box straight away. Only rows are sent here; the heavy
     * files (iframes, images, videos) still load lazily in the cards.
     */
    private function assetTree($feedbackSets, ?string $type): array
    {
        $relation = match ($type) {
            'banner' => 'banners',
            'gif'    => 'gifs',
            'video'  => 'videos',
            'social' => 'socials',
            default  => null,
        };

        if (!$relation || $feedbackSets->isEmpty()) {
            return $feedbackSets->map(fn ($set) => [
                'id' => $set->id,
                'name' => $set->name,
                'versions' => [],
            ])->values()->all();
        }

        $with = in_array($relation, ['banners', 'gifs', 'videos'], true)
            ? ["versions.$relation.size"]
            : ["versions.$relation"];
        $feedbackSets->load($with);

        return $feedbackSets->map(fn ($set) => [
            'id' => $set->id,
            'name' => $set->name,
            'versions' => $set->versions->sortBy('id')->map(fn ($version) => [
                'id' => $version->id,
                'name' => $version->name,
                'assets' => $version->{$relation}->values(),
            ])->values()->all(),
        ])->values()->all();
    }

    private function assertPreviewVisible(newPreview $preview): newPreview
    {
        if ($preview->requires_login && !Auth::check()) {
            abort(403, 'This preview requires you to be logged in.');
        }
        abort_unless($preview->canBeViewedBy(Auth::user()), 403, "You don't have access to this preview.");
        return $preview;
    }

    /** The payload for the viewer's selection: ?project=<category id>&round=<feedback id>. */
    function renderCategories(Request $request, $id)
    {
        $this->assertPreviewVisible(newPreview::findOrFail($id));

        return response()->json($this->previewPayload(
            (int) $id,
            $request->integer('project') ?: null,
            $request->integer('round') ?: null,
        ));
    }

    /**
     * Legacy: older viewers POST here when a project or round is clicked.
     * They no longer change anything for other viewers; they just answer
     * with that selection, like renderCategories.
     */
    function updateActiveCategory($id)
    {
        $category = newCategory::findOrFail($id);
        $this->assertPreviewVisible(newPreview::findOrFail($category->preview_id));

        return response()->json($this->previewPayload((int) $category->preview_id, (int) $category->id));
    }

    function updateActiveFeedback($id)
    {
        $feedback = newFeedback::findOrFail($id);
        $category = $feedback->category;
        $this->assertPreviewVisible(newPreview::findOrFail($category->preview_id));

        return response()->json($this->previewPayload((int) $category->preview_id, (int) $category->id, (int) $feedback->id));
    }

    /**
     * Walk version_id (or feedback_set_id) up to its preview and gate
     * by `requires_login`. The render endpoints feed Show2's lazy-load
     * pattern (versions → assets), so each one needs the same gate as
     * the page route they support.
     */
    private function assertVersionVisible(int $versionId): void
    {
        $version = newVersion::find($versionId);
        if (!$version) {
            abort(404);
        }
        $preview = newPreview::query()
            ->whereHas('categories.feedbacks.feedbackSets.versions', fn($q) => $q->whereKey($versionId))
            ->first();
        if (!$preview) {
            abort(404);
        }
        $this->assertPreviewVisible($preview);
    }

    private function assertFeedbackSetVisible(int $feedbackSetId): void
    {
        $set = newFeedbackSet::find($feedbackSetId);
        if (!$set) {
            abort(404);
        }
        $preview = newPreview::query()
            ->whereHas('categories.feedbacks.feedbackSets', fn($q) => $q->whereKey($feedbackSetId))
            ->first();
        if (!$preview) {
            abort(404);
        }
        $this->assertPreviewVisible($preview);
    }

    function renderVersions($feedbackSet_id)
    {
        $this->assertFeedbackSetVisible((int) $feedbackSet_id);
        $versions = newVersion::where('feedback_set_id', $feedbackSet_id)->get();
        return response()->json([
            'versions' => $versions
        ]);
    }

    function renderBanners($version_id)
    {
        $this->assertVersionVisible((int) $version_id);
        $banners = newBanner::with('size')->where('version_id', $version_id)->orderBy('position')->get();
        return response()->json([
            'banners' => $banners
        ]);
    }

    function renderGifs($version_id)
    {
        $this->assertVersionVisible((int) $version_id);
        $gifs = newGif::with('size')->where('version_id', $version_id)->orderBy('position')->get();
        return response()->json([
            'gifs' => $gifs
        ]);
    }

    function renderSocials($version_id)
    {
        $this->assertVersionVisible((int) $version_id);
        $socials = newSocial::where('version_id', $version_id)->orderBy('position')->get();
        return response()->json([
            'socials' => $socials
        ]);
    }

    function renderVideos($version_id)
    {
        $this->assertVersionVisible((int) $version_id);
        $videos = newVideo::with('size')->where('version_id', $version_id)->orderBy('position')->get();
        return response()->json([
            'videos' => $videos
        ]);
    }
}
