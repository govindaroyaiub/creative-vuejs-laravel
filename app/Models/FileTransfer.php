<?php

// app/Models/FileTransfer.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class FileTransfer extends Model
{
    public $timestamps = true;
    use HasFactory;
    use LogsActivity;

    protected static $logAttributes = ['*']; // logs all attributes
    protected static $logName = 'File Transfer'; // name for this log

    protected $fillable = ['slug', 'name', 'client', 'user_id', 'file_path', 'preview_id', 'feedback_id', 'options']; // Ensure 'user_id' is fillable

    protected $casts = ['options' => 'array'];

    /** Files of a transfer built from a preview round (newer transfers). */
    public function items()
    {
        return $this->hasMany(FileTransferItem::class)->orderBy('position');
    }

    /**
     * Deleting a transfer removes its files: the listed ones, and for transfers
     * built from a preview round the whole "Transfer Files/{slug}" folder.
     * (Banner backups are not touched: they belong to the banner, for reuse.)
     */
    protected static function booted(): void
    {
        static::deleting(function (FileTransfer $t) {
            foreach (array_filter(explode(',', (string) $t->file_path)) as $rel) {
                $full = \App\Support\Media::path(trim($rel));
                if (is_file($full)) @unlink($full);
            }
            if ($t->slug && is_dir(\App\Support\Media::path('Transfer Files/'.$t->slug))) {
                \Illuminate\Support\Facades\File::deleteDirectory(\App\Support\Media::path('Transfer Files/'.$t->slug));
            }
        });
    }

    // Define the relationship
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id'); // 'user_id' should be an integer
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->useLogName('File Transfer');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }
}
