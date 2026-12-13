<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Fanpage Facebook dùng để đăng video. Access token được mã hóa, không bao giờ hiển thị lại. */
class SocialAccount extends Model
{
    use BelongsToOrganization;

    public const MODES = [
        'mock' => 'Giả lập (không đăng thật)',
        'live' => 'Đăng thật qua Facebook Graph API',
        'manual' => 'Đăng tay (tự copy lên Facebook, không cần token)',
    ];

    protected $fillable = [
        'organization_id', 'platform', 'name', 'page_id', 'mode', 'access_token', 'enabled', 'created_by',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'enabled' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (SocialAccount $account) {
            if ($account->isDirty('access_token')) {
                $token = $account->access_token;
                $account->token_last4 = $token ? substr($token, -4) : null;
            }
        });
    }

    public function videoProjects(): HasMany
    {
        return $this->hasMany(VideoProject::class);
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    public function isManual(): bool
    {
        return $this->mode === 'manual';
    }

    public function hasToken(): bool
    {
        return ! empty($this->getRawOriginal('access_token'));
    }

    public function maskedToken(): string
    {
        return $this->token_last4 ? '••••••••'.$this->token_last4 : '(chưa cấu hình)';
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->mode] ?? $this->mode;
    }

    public function isUsable(): bool
    {
        return $this->enabled && (! $this->isLive() || $this->hasToken());
    }
}
