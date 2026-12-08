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
