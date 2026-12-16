<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Tạo lại DB local đầy đủ dữ liệu mẫu để thử nghiệm mọi chức năng.
| XÓA TOÀN BỘ dữ liệu hiện có. Không chạy được ở môi trường production.
*/
Artisan::command('demo:reset {--force : Không hỏi xác nhận}', function () {
    if (app()->isProduction()) {
        $this->error('Không được chạy demo:reset ở production.');

        return 1;
    }
    $db = config('database.connections.'.config('database.default').'.database');
    if (! $this->option('force') && ! $this->confirm("Xóa toàn bộ dữ liệu trong DB \"{$db}\" và tạo lại dữ liệu mẫu?")) {
        return 0;
    }
    $this->call('migrate:fresh', ['--force' => true]);
    $this->call('db:seed', ['--class' => 'Database\\Seeders\\DemoDataSeeder', '--force' => true]);
    $this->info('Xong. Đảm bảo queue worker đang chạy (php artisan queue:work) để video/kế hoạch demo được AI xử lý.');

    return 0;
})->purpose('Tạo lại DB local với dữ liệu mẫu đầy đủ chức năng');

/*
| Tác vụ định kỳ — cần chạy bộ lập lịch:
|   local:  php artisan schedule:work
|   server: cron mỗi phút  * * * * * php /path/artisan schedule:run
*/
Artisan::command('studio:publish-scheduled', function (App\Services\Studio\StudioService $studio, App\Services\Studio\PostService $posts) {
    $n = $studio->publishDue();
    $p = $posts->publishDue();
    $this->info($n || $p ? "Đã đưa {$n} video và {$p} bài đăng tới giờ hẹn vào hàng đợi đăng fanpage." : 'Không có video / bài đăng nào tới giờ đăng.');
})->purpose('Đăng các video và bài đăng ảnh/chữ đã duyệt tới giờ hẹn');

Artisan::command('tasks:notify-overdue', function () {
    $sent = 0;
    App\Models\Task::withoutGlobalScopes()->whereNotNull('due_at')->where('due_at', '<', now())
        ->whereNotIn('status', ['done', 'cancelled'])->orderBy('id')
        ->each(function (App\Models\Task $task) use (&$sent) {
            // mỗi nhiệm vụ chỉ nhắc 1 lần/ngày
            $already = Illuminate\Notifications\DatabaseNotification::query()
                ->where('data->kind', 'task_overdue')->where('data->meta->task_id', $task->id)
                ->where('created_at', '>=', now()->startOfDay())->exists();
            if (! $already) {
                App\Support\Notifier::taskOverdue($task);
                $sent++;
            }
        });
    $this->info("Đã nhắc {$sent} nhiệm vụ quá hạn.");
})->purpose('Nhắc nhiệm vụ quá hạn (mỗi ngày)');

Illuminate\Support\Facades\Schedule::command('studio:publish-scheduled')->everyMinute()->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('tasks:notify-overdue')->dailyAt(config('notify.overdue_at'))->timezone('Asia/Ho_Chi_Minh');

Artisan::command('metrics:sync', function (App\Services\Marketing\PostMetricsService $metrics) {
    $n = $metrics->syncDue();
    $this->info("Đã cập nhật số liệu {$n} bài đăng.");
})->purpose('Lấy số liệu bài đăng fanpage (lượt xem, tiếp cận, tương tác) và cập nhật KPI chiến dịch');

Illuminate\Support\Facades\Schedule::command('metrics:sync')->hourly()->withoutOverlapping();

// Sao lưu database hằng ngày (php artisan db:backup để chạy tay)
if (config('backup.daily_at')) {
    Illuminate\Support\Facades\Schedule::command('db:backup')->dailyAt(config('backup.daily_at'))->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping();
}

/*
| PLAN §7.2: theo dõi các lần chạy bị gián đoạn. Worker / máy chủ dừng giữa chừng làm AI Run kẹt ở "đang chạy"
| và video kẹt ở "đang làm phim" / "đang đăng" → đánh dấu lỗi, báo người dùng để chạy lại. Không tự đăng lại.
*/
Artisan::command('ai:recover-stale', function (
    App\Services\Ai\AiManagerService $plans,
    App\Services\Ai\AgentExecutionService $agents,
    App\Services\Studio\StudioService $studio,
    App\Services\Studio\PostService $posts,
) {
    $message = 'Lần chạy bị gián đoạn (máy chủ hoặc hàng đợi dừng giữa chừng). Hãy chạy lại.';
    $runs = 0;
    App\Models\AiRun::withoutGlobalScopes()->where('status', 'running')
        ->where('started_at', '<', now()->subMinutes(config('ai.stale_run_minutes')))
        ->orderBy('id')->each(function (App\Models\AiRun $run) use ($plans, $agents, $studio, $posts, $message, &$runs) {
            match (true) {
                $run->video_project_id !== null => $studio->abandonScriptRun($run, $message),
                $run->social_post_id !== null => $posts->abandonRun($run, $message),
                $run->task_id !== null => $agents->abandonRun($run, $message),
                $run->ai_plan_id !== null => $plans->abandonRun($run, $message),
                default => $run->update(['status' => 'failed', 'finished_at' => now(), 'error_code' => 'INTERRUPTED', 'error_message' => $message]),
            };
            App\Services\AuditLogger::log('ai_run.interrupted', $run, ['type' => $run->type]);
            $runs++;
        });
    $minutes = config('studio.video.stale_minutes');
    $videos = $studio->recoverStale($minutes);
    $postsFixed = $posts->recoverStalePublishing($minutes);
    $this->info("Đã xử lý {$runs} AI Run, {$videos['render']} video làm phim, ".($videos['publish'] + $postsFixed).' lần đăng bị gián đoạn.');
})->purpose('Đánh dấu lỗi các AI Run / video / bài đăng bị kẹt do worker dừng giữa chừng');

Illuminate\Support\Facades\Schedule::command('ai:recover-stale')->everyTenMinutes()->withoutOverlapping();

// Chính sách lưu trữ (config/retention.php): dọn dữ liệu cũ mỗi ngày
Illuminate\Support\Facades\Schedule::command('data:prune')->dailyAt('03:00')->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping();

// Chỉ giữ file video trong VIDEO_RETENTION_DAYS ngày gần nhất (mặc định và tối đa 30) trên kho lưu trữ video
Illuminate\Support\Facades\Schedule::command('video:prune')->dailyAt('03:30')->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping();
