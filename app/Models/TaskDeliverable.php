<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Một phiên bản kết quả của nhiệm vụ (do Agent tạo hoặc người chỉnh sửa). */
class TaskDeliverable extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'version', 'summary', 'content', 'meta', 'source', 'ai_run_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'version' => 'integer'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(AiRun::class, 'ai_run_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Markdown → HTML an toàn (bỏ HTML thô, chặn link nguy hiểm). */
    public function html(): string
    {
        return Str::markdown($this->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
