<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiPlanVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ai_plan_id', 'version', 'content', 'source', 'ai_run_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['content' => 'array', 'version' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AiPlan::class, 'ai_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
