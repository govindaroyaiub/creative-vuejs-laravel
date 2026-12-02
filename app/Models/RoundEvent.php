<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One step in a round's life: approved, delivered, withdrawn, and so on.
 * Rows are only ever added (by App\Services\RoundLifecycle), never edited.
 */
class RoundEvent extends Model
{
    public const UPDATED_AT = null;

    public const APPROVED = 'approved';                 // client, in the viewer (Phase 3)
    public const MARKED_APPROVED = 'marked_approved';   // staff, on the client's behalf
    public const WITHDRAWN = 'withdrawn';               // approval taken back
    public const ISSUE_REPORTED = 'issue_reported';     // client, after delivery (Phase 3)
    public const DELIVERED = 'delivered';
    public const DELIVERY_WITHDRAWN = 'delivery_withdrawn';

    protected $fillable = ['feedback_id', 'type', 'user_id', 'guest_id', 'note', 'data'];

    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function round()
    {
        return $this->belongsTo(newFeedback::class, 'feedback_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function guest()
    {
        return $this->belongsTo(Guest::class);
    }

    /** "Sarah (talpa.nl)" or the user's name. */
    public function actorName(): ?string
    {
        return $this->guest?->label ?? $this->user?->label;
    }
}
