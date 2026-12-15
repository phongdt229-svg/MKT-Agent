<?php

namespace App\Console\Commands;

use App\Services\DataTransfer\FullPackage;
use Illuminate\Console\Command;

/**
 * Nhập gói toàn bộ: GHI ĐÈ database hiện tại. Luôn sao lưu trước (trừ khi --no-backup),
 * hỏi xác nhận (trừ khi --force), sau đó chạy migrate và khởi động lại hàng đợi.
 */
class ImportFullData extends Command
{
    protected $signature = 'data:import-full {path : File zip tạo bởi data:export-full}
        {--force : Không hỏi xác nhận}
        {--no-backup : Không sao lưu database hiện tại trước khi ghi đè}
        {--without-files : Không chép file tải lên}';

    protected $description = 'Nhập gói dữ liệu toàn bộ (GHI ĐÈ database hiện tại, có sao lưu trước)';

    public function handle(FullPackage $package): int
    {
        try {
            $m = $package->inspect($this->argument('path'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $db = config('database.connections.'.config('database.default').'.database');
        $this->line("Gói tạo lúc {$m['created_at']} từ {$m['app_url']} · migration cuối {$m['last_migration']} · {$m['files']} file");
        $this->table(['Dữ liệu', 'Số bản ghi'], collect($m['counts'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->warn("TOÀN BỘ dữ liệu trong database \"{$db}\" (".config('app.env').') sẽ bị thay bằng dữ liệu trong gói.');
        if (! $this->option('force') && ! $this->confirm('Tiếp tục ghi đè?', false)) {
            $this->line('Đã hủy, không thay đổi gì.');

            return self::SUCCESS;
        }

        if (! $this->option('no-backup')) {
            $this->line('Sao lưu database hiện tại…');
            if ($this->call('db:backup') !== self::SUCCESS) {
                $this->error('Sao lưu thất bại nên dừng lại (dùng --no-backup nếu chắc chắn không cần).');

                return self::FAILURE;
            }
        }

        try {
            $r = $package->import($this->argument('path'), ! $this->option('without-files'));
        } catch (\Throwable $e) {
            report($e);
            $this->error('Nhập thất bại: '.$e->getMessage());
            $this->line('Khôi phục từ bản sao lưu trong storage/app/backups nếu database đang dở dang.');

            return self::FAILURE;
        }

        $this->call('migrate', ['--force' => true]);
        $this->callSilently('cache:clear');
        $this->callSilently('queue:restart');

        $this->info("Đã nhập xong. Chép {$r['files']} file tải lên.");
        if ($r['secrets_cleared']) {
            $this->warn(count($r['secrets_cleared']).' API key / token được mã hóa bằng APP_KEY của máy cũ nên đã xóa: '
                .'nhập lại ở AI Provider, Cấu hình làm phim và Fanpage (hoặc dùng cùng APP_KEY với máy xuất gói).');
        }
        $this->line('Người dùng đăng nhập bằng tài khoản / mật khẩu của dữ liệu trong gói.');

        return self::SUCCESS;
    }
}
