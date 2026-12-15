<?php

namespace App\Console\Commands;

use App\Services\DataTransfer\FullPackage;
use Illuminate\Console\Command;

/** Đóng gói toàn bộ database + file tải lên để chuyển sang máy khác (VD local → production). */
class ExportFullData extends Command
{
    protected $signature = 'data:export-full {--output= : Đường dẫn file zip (mặc định storage/app/exports/...)} {--without-files : Không kèm file đã tải lên}';

    protected $description = 'Đóng gói toàn bộ dữ liệu (database + file tải lên) để chuyển lên production';

    public function handle(FullPackage $package): int
    {
        $path = $this->option('output') ?: storage_path('app/exports/mkt-agent-full-'.now('Asia/Ho_Chi_Minh')->format('Ymd-His').'.zip');
        try {
            $r = $package->export($path, ! $this->option('without-files'));
        } catch (\Throwable $e) {
            $this->error('Đóng gói thất bại: '.$e->getMessage());

            return self::FAILURE;
        }
        $m = $r['manifest'];
        $this->info('Đã tạo gói: '.$r['path'].' ('.number_format(filesize($r['path']) / 1048576, 1).' MB)');
        $this->table(['Dữ liệu', 'Số bản ghi'], collect($m['counts'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->line("File tải lên: {$m['files']} · migration cuối: {$m['last_migration']}");
        $this->warn('Gói chứa dữ liệu thật (người dùng, khách tiềm năng…): chỉ chép qua kênh an toàn và xóa sau khi nhập xong.');
        $this->line('Trên production: php artisan data:import-full <đường-dẫn-gói>');

        return self::SUCCESS;
    }
}
