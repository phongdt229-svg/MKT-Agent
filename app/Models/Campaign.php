<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Campaign extends Model
{
    use BelongsToOrganization, SoftDeletes;

    public const STATUSES = [
        'draft' => 'Nháp',
        'planning' => 'Đang lập kế hoạch',
        'active' => 'Đang chạy',
        'paused' => 'Tạm dừng',
        'completed' => 'Hoàn thành',
        'archived' => 'Lưu trữ',
    ];

    protected $fillable = [
        'organization_id',
        'name', 'objective', 'target_audience', 'channels', 'budget', 'currency',
        'start_at', 'end_at', 'status', 'owner_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'budget' => 'decimal:2',
            'start_at' => 'date',
            'end_at' => 'date',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(AiPlan::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
