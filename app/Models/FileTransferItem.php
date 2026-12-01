<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One delivered file of a transfer: where it sits (folder) and its clean name. */
class FileTransferItem extends Model
{
    protected $fillable = ['file_transfer_id', 'folder', 'name', 'path', 'kind', 'size', 'source_type', 'source_id', 'position'];

    public function transfer()
    {
        return $this->belongsTo(FileTransfer::class, 'file_transfer_id');
    }
}
