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
