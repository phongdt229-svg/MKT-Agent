<?php

namespace App\Services\Marketing;

use App\Models\AiRun;
use App\Models\Campaign;
use App\Models\CampaignKpi;
use App\Models\Lead;
use App\Models\TrackedLink;
use App\Models\SocialPost;
use App\Models\User;
use App\Models\VideoProject;
use App\Models\VideoUsage;
use App\Support\Notifier;

/**
 * Hiệu quả chiến dịch: cộng số liệu các bài đã đăng, so với KPI, tính chi phí (quảng cáo + AI)
 * và chi phí trên mỗi kết quả.
 */
class CampaignPerformance
{
    /** @return array<string, mixed> */
    public static function build(Campaign $campaign): array
    {
        // Mọi bài đã đăng của chiến dịch: video + bài chữ / ảnh / album
        $published = fn (string $model) => $model::withoutGlobalScopes()->where('campaign_id', $campaign->id)
            ->where('status', 'published')->get();
        $videos = $published(VideoProject::class)->concat($published(SocialPost::class))
            ->sortByDesc('published_at')->values();

        $sum = fn (string $k) => (int) $videos->sum(fn ($v) => (int) ($v->metrics[$k] ?? 0));
        $totals = [
            'posts' => $videos->count(),
            'views' => $sum('views'),
            'reach' => $sum('reach'),
            'impressions' => $sum('impressions'),
            'reactions' => $sum('reactions'),
            'comments' => $sum('comments'),
            'shares' => $sum('shares'),
            'clicks' => $sum('clicks'),
        ];
        $totals['link_clicks'] = (int) TrackedLink::withoutGlobalScopes()->where('campaign_id', $campaign->id)->sum('clicks');
        $formLeads = Lead::withoutGlobalScopes()->where('campaign_id', $campaign->id)->count();
        $totals['engagements'] = $totals['reactions'] + $totals['comments'] + $totals['shares'];
        $totals['engagement_rate'] = $totals['reach'] ? round($totals['engagements'] / $totals['reach'] * 100, 2) : null;

        $rate = (float) config('ai.usd_vnd_rate', 25500);
        $aiUsd = (float) AiRun::withoutGlobalScopes()->where('campaign_id', $campaign->id)->sum('estimated_cost')
            + (float) VideoUsage::withoutGlobalScopes()->where('campaign_id', $campaign->id)->sum('cost_usd');
        $cost = [
            'ad_spend' => (int) ($campaign->ad_spend ?? 0),
            'ai_usd' => round($aiUsd, 4),
            'ai_vnd' => (int) round($aiUsd * $rate),
        ];
        $cost['total'] = $cost['ad_spend'] + $cost['ai_vnd'];

        $pace = self::pace($campaign);
        $kpis = $campaign->kpis()->get()->map(function (CampaignKpi $k) use ($totals, $cost, $pace, $formLeads) {
            $actual = $k->isAuto() ? (float) ($totals[$k->metric] ?? 0) : $k->manual_actual;
            if ($k->metric === 'leads' && $formLeads) {
                $actual = (float) $actual + $formLeads; // số nhập tay (kênh khác) + khách từ form
            }
            $progress = $actual !== null && $k->target > 0 ? round($actual / $k->target * 100, 1) : null;
            $meta = CampaignKpi::METRICS[$k->metric] ?? CampaignKpi::METRICS['custom'];
            $status = match (true) {
                $progress === null => 'no_data',
                $progress >= 100 => 'achieved',
                $pace === null => 'running',
                $progress >= $pace - 10 => 'on_track',
                default => 'behind',
            };

            return [
                'model' => $k, 'name' => $k->name(), 'icon' => $k->icon(), 'auto' => $k->isAuto(),
                'target' => $k->target, 'actual' => $actual, 'progress' => $progress, 'status' => $status,
                'cost_label' => $meta['cost_label'],
                'cost_per' => $meta['cost_label'] && $actual > 0 && $cost['total'] > 0 ? (int) round($cost['total'] / $actual * $meta['per']) : null,
            ];
        });

        $revenue = $kpis->firstWhere('model.metric', 'revenue')['actual'] ?? null;

        return [
            'totals' => $totals,
            'cost' => $cost,
            'kpis' => $kpis,
            'pace' => $pace,
            'roas' => $revenue && $cost['total'] > 0 ? round($revenue / $cost['total'], 2) : null,
            'videos' => $videos,
            'synced_at' => $videos->max('metrics_synced_at'),
        ];
    }

    /** % thời gian chiến dịch đã trôi qua (null nếu thiếu ngày). */
    public static function pace(Campaign $campaign): ?float
    {
        if (! $campaign->start_at || ! $campaign->end_at || $campaign->end_at->lte($campaign->start_at)) {
            return null;
        }
        $total = $campaign->start_at->diffInSeconds($campaign->end_at->copy()->endOfDay());
        $elapsed = $campaign->start_at->diffInSeconds(now(), false);

        return round(max(0, min(100, $elapsed / $total * 100)), 1);
    }

    /** Báo chủ chiến dịch + quản lý khi một KPI lần đầu đạt mục tiêu. */
    public static function checkAchievements(Campaign $campaign): void
    {
        foreach (self::build($campaign)['kpis'] as $row) {
            /** @var CampaignKpi $kpi */
            $kpi = $row['model'];
            if ($row['status'] === 'achieved' && ! $kpi->achieved_at) {
                $kpi->forceFill(['achieved_at' => now()])->save();
                $users = Notifier::managers($campaign->organization_id)->push($campaign->owner_id ? User::find($campaign->owner_id) : null)->filter()->unique('id');
                Notifier::send($users, 'kpi_achieved', "🎯 Đạt KPI: {$row['name']}",
                    "Chiến dịch “{$campaign->name}” đã đạt ".self::fmt($row['actual'])." / mục tiêu ".self::fmt($row['target']).'.',
                    route('campaigns.show', $campaign).'#kpi', '🎯', ['campaign_id' => $campaign->id, 'kpi_id' => $kpi->id]);
            } elseif ($row['status'] !== 'achieved' && $kpi->achieved_at) {
                $kpi->forceFill(['achieved_at' => null])->save(); // mục tiêu bị nâng lên → cho phép báo lại
            }
        }
    }

    public static function fmt(?float $n): string
    {
        return $n === null ? '—' : number_format($n, fmod($n, 1) ? 1 : 0, ',', '.');
    }
}
