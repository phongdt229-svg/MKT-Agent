<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'user_id', 'field', 'old_value', 'new_value'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
