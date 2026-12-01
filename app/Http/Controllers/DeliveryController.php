<?php

namespace App\Http\Controllers;

use App\Http\Concerns\AuthorizesPreviewAccess;
use App\Models\newBanner;
use App\Models\newCategory;
use App\Models\newFeedback;
use App\Services\Delivery\DeliveryBuilder;
use App\Models\FileTransfer;
use App\Services\NotificationService;
use App\Services\RoundLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

/**
 * A round's lifecycle on the Update page (In review -> Approved -> Delivered).
 *
 * "Deliver creatives" (the wizard), once the round is approved:
 *  1. names    – GET  plan (with / without Version and Set names)
 *  2. backups  – POST a backup image per HTML5 banner
 *  3. preview  – the same plan, shown as folders
 *  4. create   – POST deliver: builds the transfer; it replaces the project's
 *                current delivery, whose link keeps working
 *
 * Plus: mark approved (staff, for approvals by email/phone), withdraw the
 * approval, withdraw a delivery, and the round's history.
 */
class DeliveryController extends Controller
{
    use AuthorizesPreviewAccess;

    public function __construct(private DeliveryBuilder $builder, private RoundLifecycle $lifecycle) {}

    public function plan(Request $request, int $id)
    {
        $round = newFeedback::with('category.preview')->findOrFail($id);
        $this->authorizeFeedback($round);

        $plan = $this->builder->plan($round, $request->boolean('version_name'), $request->boolean('set_name'));
        $category = $round->category;

        $banners = $plan['type'] === 'banner'
            ? collect($plan['items'])->where('kind', 'main')->map(function ($i) use ($plan) {
                $b = newBanner::with('size')->find($i['source_id']);

                return [
                    'id' => $b->id,
                    'size' => $b->size ? "{$b->size->width}x{$b->size->height}" : null,
                    'width' => $b->size?->width,
                    'height' => $b->size?->height,
                    'path' => $b->path,
                    'backup_path' => $b->backup_path,
                    'folder' => trim($i['bundle'].'/'.$i['folder'], '/'),
                    'backup_name' => collect($plan['items'])->firstWhere(fn ($x) => $x['kind'] === 'backup' && $x['source_id'] === $b->id)['name'] ?? null,
                ];
            })->values()
            : [];

        return response()->json([
            'root' => $plan['root'],
            'type' => $plan['type'],
            'bundles' => $plan['bundles'],
            'items' => collect($plan['items'])->map(fn ($i) => array_intersect_key($i, array_flip(['bundle', 'folder', 'name', 'kind', 'source_type', 'source_id'])))->values(),
            'missingBackups' => $plan['missingBackups'],
            'banners' => $banners,
            'hasVersionNames' => $round->feedbackSets->contains(fn ($v) => filled($v->name)),
            'hasSetNames' => $round->feedbackSets->flatMap->versions->contains(fn ($s) => filled($s->name)),
            // The real names, so the options say what they would add.
            'versionNames' => $round->feedbackSets->pluck('name')->filter(fn ($n) => filled($n))->unique()->values(),
            'setNames' => $round->feedbackSets->flatMap->versions->pluck('name')->filter(fn ($n) => filled($n))->unique()->values(),
            'defaults' => [
                // Preview – Project (the round is not part of the name).
                'transfer_name' => trim(($category->preview?->name ?? '').' – '.($category->name ?? ''), ' –'),
                'client_name' => $category->preview?->client?->name,
            ],
            'isApproved' => (bool) $round->is_approved,
            'isDelivered' => (bool) $round->is_delivered,
            // The delivery this one would replace (its link keeps working).
            'replaces' => $this->currentDelivery($round),
        ]);
    }

    public function uploadBackup(Request $request, int $id)
    {
        $banner = newBanner::findOrFail($id);
        $this->authorizeBanner($banner);
        $request->validate(['file' => 'required|file|mimes:jpg,jpeg,png,gif|max:5120']);

        $dir = \App\Support\Media::path('uploads/banners/backups');
        File::ensureDirectoryExists($dir);
        $file = $request->file('file');
        $name = $banner->id.'_'.time().'.'.strtolower($file->getClientOriginalExtension());
        $file->move($dir, $name);

        if ($banner->backup_path && is_file(\App\Support\Media::path($banner->backup_path))) {
            @unlink(\App\Support\Media::path($banner->backup_path));
        }
        $banner->update(['backup_path' => 'uploads/banners/backups/'.$name]);

        return response()->json(['backup_path' => $banner->backup_path]);
    }

    public function deliver(Request $request, int $id)
    {
        $round = newFeedback::with('category.preview.client')->findOrFail($id);
        $this->authorizeFeedback($round);
        $data = $request->validate([
            'version_name' => 'boolean',
            'set_name' => 'boolean',
            'transfer_name' => 'required|string|max:255',
            'client_name' => 'nullable|string|max:255',
        ]);

        if (! $round->is_approved) {
            return response()->json(['message' => 'Waiting for client approval. Mark the round as approved first.'], 422);
        }
        if ($round->is_delivered) {
            return response()->json(['message' => 'This round is already delivered.'], 422);
        }

        try {
            $transfer = $this->builder->build(
                $round, (bool) ($data['version_name'] ?? false), (bool) ($data['set_name'] ?? false),
                (int) Auth::id(), $data['transfer_name'], $data['client_name'] ?? null,
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->lifecycle->delivered($round, $transfer, (int) Auth::id());
        NotificationService::notifyFeedbackApproved($round, Auth::id());

        return response()->json([
            'slug' => $transfer->slug,
            'url' => route('file-transfers-view', $transfer->slug),
            'files' => $transfer->items()->count(),
        ]);
    }

    public function markApproved(Request $request, int $id)
    {
        $round = newFeedback::with('category.preview')->findOrFail($id);
        $this->authorizeFeedback($round);
        $data = $request->validate(['note' => 'required|string|max:1000'], [
            'note.required' => 'Say how the client approved, e.g. "Approved by email, 2 Dec".',
        ]);

        $response = $this->apply(fn () => $this->lifecycle->markApproved($round, (int) Auth::id(), $data['note']), $round);
        if ($response->isSuccessful()) {
            app(\App\Services\ReviewNotifier::class)->staffDecision($round, 'marked_approved', Auth::user(), $data['note']);
        }

        return $response;
    }

    public function withdrawApproval(Request $request, int $id)
    {
        $round = newFeedback::with('category.preview')->findOrFail($id);
        $this->authorizeFeedback($round);
        $data = $request->validate(['note' => 'nullable|string|max:1000']);

        $response = $this->apply(fn () => $this->lifecycle->withdrawApproval($round, (int) Auth::id(), $data['note'] ?? null), $round);
        if ($response->isSuccessful()) {
            app(\App\Services\ReviewNotifier::class)->staffDecision($round, 'withdrawn', Auth::user(), $data['note'] ?? null);
        }

        return $response;
    }

    public function withdrawDelivery(Request $request, int $id)
    {
        $round = newFeedback::with('category.preview')->findOrFail($id);
        $this->authorizeFeedback($round);
        $data = $request->validate(['note' => 'required|string|max:1000'], [
            'note.required' => 'Say why the delivery is withdrawn.',
        ]);

        $response = $this->apply(fn () => $this->lifecycle->withdrawDelivery($round, (int) Auth::id(), $data['note']), $round);
        if ($response->isSuccessful()) {
            NotificationService::notifyFeedbackDisapproved($round, Auth::id());
        }

        return $response;
    }

    /** The round's state and history, for the Update page. */
    public function status(int $id)
    {
        $round = newFeedback::with('category.preview')->findOrFail($id);
        $this->authorizeFeedback($round);

        return response()->json($this->statusOf($round));
    }

    private function apply(callable $change, newFeedback $round)
    {
        try {
            $change();
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->statusOf($round->fresh()));
    }

    private function statusOf(newFeedback $round): array
    {
        $round->load(['approver:id,name', 'approverGuest', 'events.user:id,name', 'events.guest']);
        $transfer = $this->lifecycle->transferFor($round);
        $replacedBy = null;
        if ($round->is_delivered && $transfer && $round->category?->file_transfer_id !== $transfer->id) {
            $replacedBy = newFeedback::where('category_id', $round->category_id)->where('is_delivered', true)
                ->whereKeyNot($round->id)->orderByDesc('delivered_at')->value('name');
        }

        return [
            'id' => $round->id,
            'is_approved' => (int) $round->is_approved,
            'approved_at' => $round->approved_at?->toIso8601String(),
            'approved_by' => $round->approvedByName(),
            'approval_note' => $round->approval_note,
            'is_delivered' => (int) $round->is_delivered,
            'delivered_at' => $round->delivered_at?->toIso8601String(),
            'transfer' => $transfer ? ['slug' => $transfer->slug, 'url' => route('file-transfers-view', $transfer->slug)] : null,
            'replaced_by' => $replacedBy,
            'events' => $round->events->map(fn ($e) => [
                'id' => $e->id,
                'type' => $e->type,
                'by' => $e->actorName(),
                'note' => $e->note,
                'at' => $e->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    /** The project's current delivery from another round, which a new one would replace. */
    private function currentDelivery(newFeedback $round): ?array
    {
        $transfer = $round->category?->file_transfer_id ? FileTransfer::find($round->category->file_transfer_id) : null;
        if (! $transfer || $transfer->feedback_id === $round->id) {
            return null;
        }
        $name = $transfer->feedback_id ? newFeedback::whereKey($transfer->feedback_id)->value('name') : null;

        return ['round' => $name, 'name' => $transfer->name, 'url' => route('file-transfers-view', $transfer->slug)];
    }
}
