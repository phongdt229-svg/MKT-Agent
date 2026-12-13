<?php

namespace App\Services\Marketing;

use Illuminate\Support\Collection;

/**
 * Gợi ý tối ưu từ số liệu đã có (không gọi AI): so tỉ lệ tương tác (tương tác / tiếp cận)
 * theo loại bài, khung giờ và thứ trong tuần.
 */
class ContentInsights
{
    /** Ít hơn số bài này thì chưa đủ để so sánh một nhóm. */
    public const MIN_POSTS = 3;

    private const DAYS = [1 => 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy', 'Chủ nhật'];

    /**
     * @param  Collection<int, array<string, mixed>>  $rows  dòng báo cáo hiệu quả (video, kind, reach, engagements)
     * @return list<array{title: string, best: string, rate: float, posts: int, worst: string, worst_rate: float}>
     */
    public static function build(Collection $rows): array
    {
        $rows = $rows->filter(fn ($r) => $r['reach'] > 0 && $r['video']->published_at);
        $local = fn ($r) => $r['video']->published_at->copy()->setTimezone('Asia/Ho_Chi_Minh');
        $groupings = [
            'Loại bài' => fn ($r) => $r['kind'],
            'Khung giờ đăng' => fn ($r) => match (true) {
                $local($r)->hour < 5 => 'Đêm (0–5h)',
                $local($r)->hour < 11 => 'Sáng (5–11h)',
                $local($r)->hour < 14 => 'Trưa (11–14h)',
                $local($r)->hour < 18 => 'Chiều (14–18h)',
                default => 'Tối (18–24h)',
            },
            'Ngày trong tuần' => fn ($r) => self::DAYS[$local($r)->dayOfWeekIso],
        ];

        $out = [];
        foreach ($groupings as $title => $key) {
            $groups = $rows->groupBy($key)->filter(fn ($g) => $g->count() >= self::MIN_POSTS)
                ->map(fn ($g, $name) => ['name' => $name, 'posts' => $g->count(), 'rate' => round($g->sum('engagements') / $g->sum('reach') * 100, 2)])
                ->sortByDesc('rate')->values();
            if ($groups->count() < 2 || $groups->first()['rate'] <= $groups->last()['rate']) {
                continue;
            }
            [$best, $worst] = [$groups->first(), $groups->last()];
            $out[] = ['title' => $title, 'best' => $best['name'], 'rate' => $best['rate'], 'posts' => $best['posts'], 'worst' => $worst['name'], 'worst_rate' => $worst['rate']];
        }

        return $out;
    }
}
