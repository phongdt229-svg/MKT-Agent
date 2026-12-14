<?php

namespace App\Console\Commands;

use App\Models\AiRun;
use App\Models\AuditLog;
use App\Models\Lead;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/** Xóa / làm gọn dữ liệu cũ theo config/retention.php (PLAN §7.1: chính sách lưu trữ và xóa dữ liệu). */
class PruneData extends Command
{
    protected $signature = 'data:prune {--dry-run : Chỉ đếm, không xóa}';

    protected $description = 'Xóa dữ liệu cũ theo chính sách lưu trữ (thông báo, đầu ra AI thô, job lỗi, khách tiềm năng, audit log)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $c = config('retention');
        $rows = [];

        $rows[] = $this->apply('Thông báo đã đọc', $c['notifications_read_days'], fn ($before) => DatabaseNotification::query()
            ->whereNotNull('read_at')->where('created_at', '<', $before), $dry);
        $rows[] = $this->apply('Thông báo chưa đọc', $c['notifications_unread_days'], fn ($before) => DatabaseNotification::query()
            ->whereNull('read_at')->where('created_at', '<', $before), $dry);
        $rows[] = $this->apply('Đầu ra thô AI Run', $c['ai_run_output_days'], fn ($before) => AiRun::withoutGlobalScopes()
            ->whereNotNull('output')->where('created_at', '<', $before), $dry, update: ['output' => null]);
        $rows[] = $this->apply('Job hàng đợi lỗi', $c['failed_jobs_days'], fn ($before) => DB::table('failed_jobs')
            ->where('failed_at', '<', $before), $dry);
        $rows[] = $this->apply('Khách tiềm năng', $c['leads_days'], fn ($before) => Lead::withoutGlobalScopes()
            ->where('created_at', '<', $before), $dry);
        $rows[] = $this->apply('Audit Log', $c['audit_logs_days'], fn ($before) => AuditLog::withoutGlobalScopes()
            ->where('created_at', '<', $before), $dry);

        if (! $dry) {
            $this->callSilently('auth:clear-resets'); // token đặt lại mật khẩu đã hết hạn
        }
        $this->table(['Dữ liệu', 'Giữ', $dry ? 'Sẽ xử lý' : 'Đã xử lý'], $rows);

        return self::SUCCESS;
    }

    private function apply(string $label, int $days, callable $query, bool $dry, ?array $update = null): array
    {
        if ($days <= 0) {
            return [$label, 'vĩnh viễn', 0];
        }
        $q = $query(now()->subDays($days));
        $n = $dry ? $q->count() : ($update ? $q->update($update) : $q->delete());

        return [$label, "{$days} ngày", $n];
    }
}
