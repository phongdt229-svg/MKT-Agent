<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Link ngắn /l/{code} gắn UTM, đếm lượt bấm. Không lưu thông tin người bấm. */
class TrackedLink extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['organization_id', 'campaign_id', 'created_by', 'name', 'code', 'target_url', 'utm_source', 'utm_medium'];

    protected function casts(): array
    {
        return ['clicks' => 'integer', 'last_clicked_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function shortUrl(): string
    {
        return route('links.follow', $this->code);
    }

    /** Địa chỉ đích kèm UTM; giữ nguyên tham số và #anchor sẵn có. */
    public function destination(): string
    {
        [$url, $fragment] = array_pad(explode('#', $this->target_url, 2), 2, null);
        $utm = http_build_query([
            'utm_source' => $this->utm_source,
            'utm_medium' => $this->utm_medium,
            'utm_campaign' => Str::slug($this->campaign()->withoutGlobalScopes()->value('name') ?? $this->name),
        ]);

        return $url.(str_contains($url, '?') ? '&' : '?').$utm.($fragment === null ? '' : '#'.$fragment);
    }
}
