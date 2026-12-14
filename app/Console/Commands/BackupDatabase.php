<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Sao lưu database thành file .sql.gz (MySQL / MariaDB qua mysqldump) hoặc .sqlite.gz (SQLite),
 * lưu ở storage/app/backups và chỉ giữ N bản mới nhất.
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep= : Số bản giữ lại (mặc định BACKUP_KEEP)}';

    protected $description = 'Sao lưu database (nén .gz) và xóa bản sao lưu cũ';

    public function handle(): int
    {
        $name = config('database.default');
        $conn = config("database.connections.{$name}");
        $dir = storage_path('app/'.trim(config('backup.path'), '/'));
        File::ensureDirectoryExists($dir);
        $stamp = now('Asia/Ho_Chi_Minh')->format('Ymd-His'); // giờ Việt Nam

        try {
            $file = match ($conn['driver']) {
                'mysql', 'mariadb' => $this->dumpMysql($conn, "{$dir}/db-{$stamp}.sql"),
                'sqlite' => $this->copySqlite($conn, "{$dir}/db-{$stamp}.sqlite"),
                default => throw new \RuntimeException("Chưa hỗ trợ sao lưu driver {$conn['driver']}."),
            };
        } catch (\Throwable $e) {
            $this->error('Sao lưu thất bại: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $removed = $this->prune($dir, (int) ($this->option('keep') ?: config('backup.keep')));
        $this->info(sprintf('Đã sao lưu: %s (%s KB)%s', $file, number_format(filesize($file) / 1024, 0, ',', '.'), $removed ? " · đã xóa {$removed} bản cũ" : ''));

        return self::SUCCESS;
    }

    private function dumpMysql(array $c, string $sql): string
    {
        $args = [
            config('backup.mysqldump'), '--single-transaction', '--quick', '--routines', '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'],
            '--result-file='.$sql, $c['database'],
        ];
        // Mật khẩu qua biến môi trường, không lộ trên danh sách tiến trình
        $process = new Process($args, null, ['MYSQL_PWD' => (string) $c['password']], null, config('backup.timeout'));
        $process->run();
        if (! $process->isSuccessful() || ! is_file($sql) || filesize($sql) === 0) {
            @unlink($sql);
            throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump không tạo được file (kiểm tra BACKUP_MYSQLDUMP).');
        }

        return $this->gzip($sql);
    }

    private function copySqlite(array $c, string $target): string
    {
        $source = $c['database'];
        if (! is_file($source)) {
            throw new \RuntimeException("Không thấy file SQLite: {$source}");
        }
        copy($source, $target);

        return $this->gzip($target);
    }

    /** Nén theo từng khối để không tốn RAM với DB lớn. */
    private function gzip(string $path): string
    {
        $gz = $path.'.gz';
        $in = fopen($path, 'rb');
        $out = gzopen($gz, 'wb6');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1024 * 1024));
        }
        fclose($in);
        gzclose($out);
        unlink($path);

        return $gz;
    }

    private function prune(string $dir, int $keep): int
    {
        $files = collect(File::files($dir))
            ->filter(fn ($f) => preg_match('/^db-\d{8}-\d{6}\.(sql|sqlite)\.gz$/', $f->getFilename()))
            ->sortByDesc(fn ($f) => $f->getFilename())->values();
        $old = $files->slice(max(1, $keep));
        $old->each(fn ($f) => File::delete($f->getPathname()));

        return $old->count();
    }
}
