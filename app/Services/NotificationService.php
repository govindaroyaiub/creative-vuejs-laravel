<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;

class NotificationService
{
    /**
     * Batching state for consolidating multiple notifications
     */
    protected static $batchingEnabled = false;
    protected static $batchedItems = [];
    protected static $batchPreviewId = null;
    protected static $batchActorId = null;

    /**
     * Enable notification batching for bulk operations
     */
    public static function beginBatch($previewId, $actorId = null)
    {
        self::$batchingEnabled = true;
        self::$batchedItems = [];
        self::$batchPreviewId = $previewId;
        self::$batchActorId = $actorId;
    }

    /**
     * Disable batching and send consolidated notification
     */
    public static function endBatch()
    {
        if (self::$batchingEnabled && !empty(self::$batchedItems)) {
            self::sendConsolidatedNotification();
        }

        self::$batchingEnabled = false;
        self::$batchedItems = [];
        self::$batchPreviewId = null;
        self::$batchActorId = null;
    }

    /**
     * Add item to batch
     */
    protected static function addToBatch($type, $data)
    {
        self::$batchedItems[] = [
            'type' => $type,
            'data' => $data,
        ];
    }

    /**
     * Send a consolidated notification for preview creation with all components
     */
    protected static function sendConsolidatedNotification()
    {
        $preview = \App\Models\newPreview::find(self::$batchPreviewId);
        if (!$preview) {
            return;
        }

        $categories = [];
        $feedbacks = [];
        $feedbackSets = [];
        $versions = [];

        foreach (self::$batchedItems as $item) {
            switch ($item['type']) {
                case 'category':
                    $categories[] = $item['data']['category_name'];
                    break;
                case 'feedback':
                    $feedbacks[] = $item['data']['feedback_name'];
                    break;
                case 'feedback_set':
                    $feedbackSets[] = $item['data']['feedback_set_name'];
                    break;
                case 'version':
                    $versions[] = $item['data']['version_name'];
                    break;
            }
        }

        // Build a consolidated message
        $message = "New preview '{$preview->name}' was created with ";
        $parts = [];

        if (!empty($categories)) {
            $parts[] = count($categories) . " " . (count($categories) === 1 ? "category" : "categories");
        }
        if (!empty($feedbacks)) {
            $parts[] = count($feedbacks) . " " . (count($feedbacks) === 1 ? "feedback" : "feedbacks");
        }
        if (!empty($feedbackSets)) {
            $parts[] = count($feedbackSets) . " feedback " . (count($feedbackSets) === 1 ? "set" : "sets");
        }
        if (!empty($versions)) {
            $parts[] = count($versions) . " " . (count($versions) === 1 ? "version" : "versions");
        }

        $message .= implode(', ', $parts);

        self::notifyPreviewUsers(
            $preview->id,
            'preview_created',
            'New Preview Created',
            $message,
            "/previews/show/{$preview->slug}",
            [
                'preview_name' => $preview->name,
                'categories' => $categories,
                'feedbacks' => $feedbacks,
                'feedback_sets' => $feedbackSets,
                'versions' => $versions,
            ],
            self::$batchActorId
        );
    }

    /**
     * Notify the users who can see this preview and have the notifications
     * and previews permissions.
     *
     * "Can see" is the rule in AuthorizesPreviewAccess: Planet Nine staff,
     * users of the preview's own client, or users listed in its team_members.
     * The permission filter alone used to reach every client's accounts, so a
     * preview's names (and soon its comments) leaked to other clients.
     */
    public static function notifyPreviewUsers($previewId, $type, $title, $message, $link, $data = [], $actorId = null, $guestId = null)
    {
        foreach (self::previewRecipients($previewId, $actorId) as $user) {
            $notification = Notification::create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => $data,
                'link' => $link,
                'preview_id' => $previewId,
                'actor_id' => $actorId,
                'guest_id' => $guestId,
                'is_read' => false,
            ]);

            broadcast(new \App\Events\NotificationCreated($notification))->toOthers();
        }
    }

    /**
     * The users to tell about something on a preview, minus the one who did it.
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function previewRecipients($previewId, $actorId = null)
    {
        $preview = \App\Models\newPreview::find($previewId, ['id', 'client_id', 'team_members']);
        if (! $preview) {
            return collect();
        }

        $staffClientIds = \App\Models\Client::where('name', 'Planet Nine')->pluck('id');
        $team = array_values(array_filter(array_map('intval', (array) ($preview->team_members ?? []))));

        $users = User::where(function ($query) {
            $query->whereJsonContains('permissions', '/notifications')
                ->orWhereJsonContains('permissions', '*');
        })
            ->where(function ($query) {
                $query->whereJsonContains('permissions', '/previews')
                    ->orWhereJsonContains('permissions', '*');
            })
            ->where(function ($query) use ($preview, $staffClientIds, $team) {
                $query->whereIn('client_id', $staffClientIds)
                    ->when($preview->client_id, fn ($q) => $q->orWhere('client_id', $preview->client_id))
                    ->when($team, fn ($q) => $q->orWhereIn('id', $team));
            })
            ->get();

        return $users->reject(fn ($user) => $actorId && $user->id == $actorId)->values();
    }

    /**
     * Create notification for category creation
     */
    public static function notifyCategoryCreated($category, $actorId = null)
    {
        $preview = $category->preview;

        // If batching is enabled, add to batch instead of notifying
        if (self::$batchingEnabled) {
            self::addToBatch('category', [
                'category_id' => $category->id,
                'category_name' => $category->name,
                'preview_name' => $preview->name,
            ]);
            return;
        }

        self::notifyPreviewUsers(
            $preview->id,
            'category_created',
            'New Category Added',
            "Category '{$category->name}' was added to preview '{$preview->name}'",
            "/previews/show/{$preview->slug}",
            [
                'category_id' => $category->id,
                'category_name' => $category->name,
                'preview_name' => $preview->name,
            ],
            $actorId
        );
    }

    /**
     * Create notification for feedback creation
     */
    public static function notifyFeedbackCreated($feedback, $actorId = null)
    {
        $category = $feedback->category;
        $preview = $category->preview;

        // If batching is enabled, add to batch instead of notifying
        if (self::$batchingEnabled) {
            self::addToBatch('feedback', [
                'feedback_id' => $feedback->id,
                'feedback_name' => $feedback->name,
                'category_name' => $category->name,
                'preview_name' => $preview->name,
            ]);
            return;
        }

        self::notifyPreviewUsers(
            $preview->id,
            'feedback_created',
            'New Feedback Added',
            "Feedback '{$feedback->name}' was added to '{$category->name}' in preview '{$preview->name}'",
            "/previews/show/{$preview->slug}",
            [
                'feedback_id' => $feedback->id,
                'feedback_name' => $feedback->name,
                'category_name' => $category->name,
                'preview_name' => $preview->name,
            ],
            $actorId
        );
    }

    /**
     * Create notification for feedback set creation
     */
    public static function notifyFeedbackSetCreated($feedbackSet, $actorId = null)
    {
        $feedback = $feedbackSet->feedback;
        $category = $feedback->category;
        $preview = $category->preview;

        // If batching is enabled, add to batch instead of notifying
        if (self::$batchingEnabled) {
            self::addToBatch('feedback_set', [
                'feedback_set_id' => $feedbackSet->id,
                'feedback_set_name' => $feedbackSet->name,
                'feedback_name' => $feedback->name,
                'preview_name' => $preview->name,
            ]);
            return;
        }

        self::notifyPreviewUsers(
            $preview->id,
            'feedback_set_created',
            'New Feedback Set Added',
            "Feedback set '{$feedbackSet->name}' was added in preview '{$preview->name}'",
            "/previews/show/{$preview->slug}",
            [
                'feedback_set_id' => $feedbackSet->id,
                'feedback_set_name' => $feedbackSet->name,
                'feedback_name' => $feedback->name,
                'preview_name' => $preview->name,
            ],
            $actorId
        );
    }

    /**
     * Create notification for version creation
     */
    public static function notifyVersionCreated($version, $actorId = null)
    {
        $feedbackSet = $version->feedbackset;
        $feedback = $feedbackSet->feedback;
        $category = $feedback->category;
        $preview = $category->preview;

        // If batching is enabled, add to batch instead of notifying
        if (self::$batchingEnabled) {
            self::addToBatch('version', [
                'version_id' => $version->id,
                'version_name' => $version->name,
                'preview_name' => $preview->name,
            ]);
            return;
        }

        self::notifyPreviewUsers(
            $preview->id,
            'version_created',
            'New Version Added',
            "Version '{$version->name}' was added to preview '{$preview->name}'",
            "/previews/show/{$preview->slug}",
            [
                'version_id' => $version->id,
                'version_name' => $version->name,
                'preview_name' => $preview->name,
            ],
            $actorId
        );
    }

    /**
     * Create notification for asset creation (banner, video, gif, social)
     */
    public static function notifyAssetCreated($asset, $assetType, $actorId = null)
    {
        $version = $asset->version;
        $feedbackSet = $version->feedbackset;
        $feedback = $feedbackSet->feedback;
        $category = $feedback->category;
        $preview = $category->preview;

        $assetName = $asset->name ?? 'Untitled';

        self::notifyPreviewUsers(
            $preview->id,
            'asset_created',
            ucfirst($assetType) . ' Added',
            "New {$assetType} '{$assetName}' was added to version '{$version->name}' in preview '{$preview->name}'",
            "/previews/show/{$preview->slug}",
            [
                'asset_id' => $asset->id,
                'asset_type' => $assetType,
                'asset_name' => $assetName,
                'version_name' => $version->name,
                'preview_name' => $preview->name,
            ],
            $actorId
        );
    }

    /**
     * Create notification for feedback approval
     */
    public static function notifyFeedbackApproved($feedback, $actorId = null)
    {
        $category = $feedback->category;
        $preview = $category->preview;

        self::notifyPreviewUsers(
            $preview->id,
            'feedback_approved',
            'Round Delivered',
            "{$feedback->name} of '{$category->name}' was delivered for preview '{$preview->name}'",
            "/previews/show/{$preview->slug}",
            [
                'feedback_id' => $feedback->id,
                'feedback_name' => $feedback->name,
                'category_name' => $category->name,
                'preview_name' => $preview->name,
            ],
            $actorId
        );
    }

    /**
     * Create notification for feedback disapproval
     */
    public static function notifyFeedbackDisapproved($feedback, $actorId = null)
    {
        $category = $feedback->category;
        $preview = $category->preview;

        self::notifyPreviewUsers(
            $preview->id,
            'feedback_disapproved',
            'Delivery Withdrawn',
            "The delivery of {$feedback->name} in '{$category->name}' was withdrawn for preview '{$preview->name}'",
            "/previews/show/{$preview->slug}",
            [
                'feedback_id' => $feedback->id,
                'feedback_name' => $feedback->name,
                'category_name' => $category->name,
                'preview_name' => $preview->name,
            ],
            $actorId
        );
    }
}
