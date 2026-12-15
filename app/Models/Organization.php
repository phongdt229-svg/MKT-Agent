<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    protected $fillable = ['name', 'status', 'ai_monthly_budget_usd', 'budget_alert_percent'];

    /** API key làm phim không bao giờ được serialize ra response/log. */
    protected $hidden = ['video_api_key'];

    protected function casts(): array
    {
        return [
            'ai_monthly_budget_usd' => 'decimal:2',
            'budget_alert_percent' => 'integer',
            'budget_alert_state' => 'array',
            'video_api_key' => 'encrypted',
            'video_api_key_checked_at' => 'datetime',
        ];
    }

    /** Key làm phim đang dùng: key riêng của tổ chức, không có thì GEMINI_API_KEY trong .env. */
    public function videoApiKey(): ?string
    {
        return $this->video_api_key ?: (config('studio.video.gemini.api_key') ?: null);
    }

    /** @return 'organization'|'env'|null */
    public function videoApiKeySource(): ?string
    {
        return $this->video_api_key ? 'organization' : (config('studio.video.gemini.api_key') ? 'env' : null);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
