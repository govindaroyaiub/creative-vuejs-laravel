<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Feedback on one creative of one round, written in the viewer (Review) or the
 * Update page. Top-level comments can be resolved by the team; replies hang
 * off them (`parent_id`). The author is a user or a guest, never both.
 */
class Comment extends Model
{
    public const ASSET_TYPES = ['banner', 'video', 'social', 'gif'];

    protected $fillable = [
        'preview_id', 'feedback_id', 'asset_type', 'asset_id', 'parent_id',
        'body', 'timecode', 'user_id', 'guest_id', 'resolved_at', 'resolved_by',
    ];

    protected $casts = ['resolved_at' => 'datetime', 'timecode' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function guest()
    {
        return $this->belongsTo(Guest::class);
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function round()
    {
        return $this->belongsTo(newFeedback::class, 'feedback_id');
    }

    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function authorName(): string
    {
        return $this->guest?->label ?? $this->user?->label ?? 'Someone';
    }
}
