<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiProvider extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'name', 'type', 'base_url', 'default_model', 'fallback_model', 'models', 'api_key',
        'timeout_seconds', 'enabled', 'created_by', 'updated_by',
    ];

    /** API key không bao giờ được serialize ra response/log. */
    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'models' => 'array',
            'enabled' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AiProvider $provider) {
            if ($provider->isDirty('api_key')) {
                $key = $provider->api_key;
                $provider->api_key_last4 = $key ? substr($key, -4) : null;
            }
        });
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class, 'provider_id');
    }

    public function hasApiKey(): bool
    {
        return ! empty($this->getRawOriginal('api_key'));
    }

    public function maskedKey(): string
    {
        if ($this->api_key_last4) {
            return '••••••••'.$this->api_key_last4;
        }
        if ($this->type === 'gemini') { // Gemini có thể dùng chung GEMINI_API_KEY trong .env
            return config('ai.gemini.api_key') ? 'dùng GEMINI_API_KEY trong .env' : '(chưa có GEMINI_API_KEY trong .env)';
        }

        return '(chưa cấu hình)';
    }

    public function typeLabel(): string
    {
        return config("ai.provider_types.{$this->type}", $this->type);
    }

    /** @return list<string> */
    public function modelList(): array
    {
        return array_values(array_unique(array_filter(array_merge([$this->default_model], $this->models ?? []))));
    }
}
