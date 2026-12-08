<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agent extends Model
{
    use BelongsToOrganization;

    /** Các trường mà khi đổi sẽ tăng version cấu hình. */
    public const VERSIONED_FIELDS = [
        'name', 'role', 'description', 'system_instructions', 'provider_id', 'model',
        'input_schema', 'output_schema', 'capabilities',
    ];

    protected $fillable = [
        'organization_id',
        'name', 'code', 'role', 'description', 'system_instructions', 'provider_id', 'model',
        'input_schema', 'output_schema', 'capabilities', 'enabled', 'version',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'input_schema' => 'array',
            'output_schema' => 'array',
            'capabilities' => 'array',
            'enabled' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AgentVersion::class)->orderByDesc('version');
    }

    /** Agent chỉ được dùng khi bật và Provider của nó đang hoạt động. */
    public function isUsable(): bool
    {
        return $this->enabled && $this->provider && $this->provider->enabled;
    }

    public function effectiveModel(): ?string
    {
        return $this->model ?: $this->provider?->default_model;
    }

    public function snapshot(): array
    {
        return $this->only(array_merge(['code', 'enabled'], self::VERSIONED_FIELDS));
    }
}
