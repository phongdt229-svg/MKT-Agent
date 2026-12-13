<?php

namespace App\Support;

use App\Exceptions\BusinessRuleException;
use App\Models\AiRun;
use App\Models\Organization;
use App\Models\VideoUsage;

/**
 * Hạn mức chi tiêu AI theo tháng của tổ chức — tính CHUNG chi phí viết chữ (AI Run) và làm video (VideoUsage).
 * Chặn trước khi tiêu (ước tính) và cảnh báo Admin/Manager khi chạm ngưỡng (mặc định 80%) và khi hết ngân sách.
 */
final class AiBudget
{
    /** Hạn mức USD/tháng; 0 = không giới hạn. */
    public static function limit(int $organizationId): float
    {
        $custom = Organization::find($organizationId)?->ai_monthly_budget_usd;

        return (float) ($custom ?? config('ai.monthly_budget_usd'));
    }

    /** @return array{text: float, video: float, total: float} chi tiêu từ đầu tháng tới giờ */
    public static function spent(int $organizationId): array
    {
        $from = now()->startOfMonth();
        $text = (float) AiRun::withoutGlobalScopes()->where('organization_id', $organizationId)->where('created_at', '>=', $from)->sum('estimated_cost');
        $video = (float) VideoUsage::withoutGlobalScopes()->where('organization_id', $organizationId)->where('created_at', '>=', $from)->sum('cost_usd');

        return ['text' => round($text, 4), 'video' => round($video, 4), 'total' => round($text + $video, 4)];
    }

    /** @return array{limit: float, spent: float, text: float, video: float, remaining: ?float, percent: ?float, alert_percent: int, level: string} */
    public static function status(int $organizationId): array
    {
        $limit = self::limit($organizationId);
        $spent = self::spent($organizationId);
        $alert = (int) (Organization::find($organizationId)?->budget_alert_percent ?? 80);
        $percent = $limit > 0 ? round($spent['total'] / $limit * 100, 1) : null;

        return [
            'limit' => $limit, 'spent' => $spent['total'], 'text' => $spent['text'], 'video' => $spent['video'],
            'remaining' => $limit > 0 ? round(max(0, $limit - $spent['total']), 4) : null,
            'percent' => $percent, 'alert_percent' => $alert,
            'level' => $percent === null ? 'ok' : ($percent >= 100 ? 'exceeded' : ($percent >= $alert ? 'warning' : 'ok')),
        ];
    }

    /** Lý do không được tiêu thêm $estimate USD (null = được phép). */
    public static function blockReason(int $organizationId, float $estimate = 0.0): ?string
    {
        $limit = self::limit($organizationId);
        if ($limit <= 0) {
            return null;
        }
        $spent = self::spent($organizationId)['total'];
        if ($spent >= $limit) {
            return sprintf('Tổ chức đã dùng hết ngân sách AI của tháng ($%.2f / $%.2f). Liên hệ Admin để nâng hạn mức.', $spent, $limit);
        }
        if ($estimate > 0 && $spent + $estimate > $limit) {
            return sprintf('Chi phí ước tính $%.2f sẽ vượt ngân sách AI còn lại của tháng ($%.2f). Liên hệ Admin để nâng hạn mức.', $estimate, $limit - $spent);
        }

        return null;
    }

    public static function assertCanSpend(int $organizationId, float $estimate = 0.0): void
    {
        if ($reason = self::blockReason($organizationId, $estimate)) {
            throw new BusinessRuleException($reason, 'AI_BUDGET_EXCEEDED', 429);
        }
    }

    /** Gọi sau mỗi lần ghi nhận chi phí: báo Admin/Manager khi vượt ngưỡng cảnh báo / hết ngân sách (mỗi mức 1 lần/tháng). */
    public static function checkAlerts(int $organizationId): void
    {
        $org = Organization::find($organizationId);
        $s = self::status($organizationId);
        if (! $org || $s['percent'] === null) {
            return;
        }
        $month = now()->format('Y-m');
        $state = $org->budget_alert_state ?? [];
        $done = ($state['month'] ?? null) === $month ? (int) ($state['level'] ?? 0) : 0;
        $level = $s['percent'] >= 100 ? 100 : ($s['percent'] >= $s['alert_percent'] ? $s['alert_percent'] : 0);
        if ($level === 0 || $level <= $done) {
            return;
        }
        $org->forceFill(['budget_alert_state' => ['month' => $month, 'level' => $level]])->save();

        $money = sprintf('$%.2f / $%.2f (%s%%)', $s['spent'], $s['limit'], $s['percent']);
        [$title, $body, $icon] = $level >= 100
            ? ['Đã hết ngân sách AI tháng '.now()->format('m/Y'), "Đã dùng {$money}. Mọi yêu cầu AI mới (viết kịch bản, làm phim, lập kế hoạch) đang bị chặn tới khi nâng hạn mức hoặc sang tháng mới.", '🛑']
            : ["Ngân sách AI đã dùng {$s['percent']}%", "Đã dùng {$money} trong tháng ".now()->format('m/Y').' (viết chữ $'.number_format($s['text'], 2).', làm video $'.number_format($s['video'], 2).').', '💸'];
        Notifier::send(Notifier::managers($organizationId), 'budget_alert', $title, $body, route('reports.usage'), $icon, ['level' => $level, 'month' => $month]);
    }
}
