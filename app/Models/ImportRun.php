<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'target', 'filename', 'mode',
    'total_rows', 'created_rows', 'updated_rows', 'skipped_rows', 'failed_rows',
])]
class ImportRun extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
