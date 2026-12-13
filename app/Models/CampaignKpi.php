<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Chỉ tiêu (KPI) của chiến dịch. */
class CampaignKpi extends Model
{
    use BelongsToOrganization;

    /**
     * Danh mục chỉ số. auto = cộng từ số liệu các bài đã đăng của chiến dịch; còn lại nhập tay.
     * cost_label: tên chỉ số chi phí trên mỗi kết quả.
     */
    public const METRICS = [
        'views' => ['label' => 'Lượt xem video', 'icon' => '▶️', 'auto' => true, 'cost_label' => 'Chi phí / 1.000 lượt xem', 'per' => 1000],
        'reach' => ['label' => 'Lượt tiếp cận', 'icon' => '👥', 'auto' => true, 'cost_label' => 'Chi phí / 1.000 tiếp cận (CPM)', 'per' => 1000],
        'engagements' => ['label' => 'Lượt tương tác', 'icon' => '💬', 'auto' => true, 'cost_label' => 'Chi phí / tương tác', 'per' => 1],
        'posts' => ['label' => 'Số bài đã đăng', 'icon' => '📘', 'auto' => true, 'cost_label' => null, 'per' => 1],
        'link_clicks' => ['label' => 'Lượt bấm link theo dõi', 'icon' => '🔗', 'auto' => true, 'cost_label' => 'Chi phí / lượt bấm (CPC)', 'per' => 1],
        'leads' => ['label' => 'Khách hàng tiềm năng', 'icon' => '🧲', 'auto' => false, 'cost_label' => 'Chi phí / khách tiềm năng (CPL)', 'per' => 1],
        'orders' => ['label' => 'Đơn hàng', 'icon' => '🛒', 'auto' => false, 'cost_label' => 'Chi phí / đơn hàng (CPA)', 'per' => 1],
        'revenue' => ['label' => 'Doanh thu (đ)', 'icon' => '💰', 'auto' => false, 'cost_label' => null, 'per' => 1],
        'followers' => ['label' => 'Người theo dõi mới', 'icon' => '⭐', 'auto' => false, 'cost_label' => 'Chi phí / người theo dõi', 'per' => 1],
        'custom' => ['label' => 'Chỉ số khác', 'icon' => '🎯', 'auto' => false, 'cost_label' => null, 'per' => 1],
    ];

    protected $fillable = ['organization_id', 'campaign_id', 'metric', 'label', 'target', 'manual_actual', 'achieved_at', 'updated_by'];

    protected function casts(): array
    {
        return ['target' => 'float', 'manual_actual' => 'float', 'achieved_at' => 'datetime'];
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function isAuto(): bool
    {
        return (bool) (self::METRICS[$this->metric]['auto'] ?? false);
    }

    public function name(): string
    {
        return $this->metric === 'custom' && $this->label ? $this->label : (self::METRICS[$this->metric]['label'] ?? $this->metric);
    }

    public function icon(): string
    {
        return self::METRICS[$this->metric]['icon'] ?? '🎯';
    }
}
