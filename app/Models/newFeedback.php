<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\ResolvesPreviewName;
use Illuminate\Database\Eloquent\Model;
use App\Models\newCategory;
use App\Models\newFeedbackSet;
use App\Models\newPreview;
use App\Models\User;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class newFeedback extends Model
{
    use ResolvesPreviewName;
    use HasFactory;
    use LogsActivity;

    protected $table = 'new_feedback';

    protected $fillable = [
        'category_id',
        'name',
        'description',
        'is_active',
        'is_approved',
        'approved_at',
        'approved_by',
        'approved_by_guest',
        'approval_note',
        'is_delivered',
        'delivered_at',
        'is_storyboard',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function category()
    {
        return $this->belongsTo(newCategory::class, 'category_id');
    }

    /** Lifecycle history, newest first (see App\Services\RoundLifecycle). */
    public function events()
    {
        return $this->hasMany(RoundEvent::class, 'feedback_id')->latest('created_at')->latest('id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approverGuest()
    {
        return $this->belongsTo(Guest::class, 'approved_by_guest');
    }

    /** Who approved: "Sarah (talpa.nl)" for a guest, else the user's name. */
    public function approvedByName(): ?string
    {
        return $this->approverGuest?->label ?? $this->approver?->label;
    }

    public function feedbackSets()
    {
        return $this->hasMany(newFeedbackSet::class, 'feedback_id');
    }

    // Direct relationship to preview
    public function preview()
    {
        return $this->hasOneThrough(
            newPreview::class,
            newCategory::class,
            'id',
            'id',
            'category_id',
            'preview_id'
        );
    }

    // Accessor for preview name
    public function getPreviewNameAttribute()
    {
        return $this->previewNameVia(['category', 'preview']);
    }

    protected static $logAttributes = ['*'];
    protected static $logName = 'Feedback';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->useLogName('Feedback of: '. $this->preview_name);
    }
}
