<?php

namespace App\Services\DataTransfer;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Gói toàn bộ dữ liệu (database + file đã tải lên) để chuyển từ máy local lên production.
 * Không chứa .env. Bảng hàng đợi / cache / phiên đăng nhập không được đóng gói (mỗi máy giữ của riêng mình).
 */
class FullPackage
{
    public const FORMAT = 'mkt-agent-full';

    /** Bảng không chuyển: job của máy local không được chạy trên production; phiên / cache / token đặt lại mật khẩu là của từng máy. */
    public const SKIP_TABLES = ['jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions', 'password_reset_tokens'];

    /** Cột mã hóa bằng APP_KEY: [bảng, cột, cột 4 ký tự cuối]. */
    public const SECRETS = [
        ['ai_providers', 'api_key', 'api_key_last4'],
        ['organizations', 'video_api_key', 'video_api_key_last4'],
        ['social_accounts', 'access_token', 'token_last4'],
    ];

    /** @return array{path: string, manifest: array} */
    public function export(string $zipPath, bool $withFiles = true): array
    {
        $conn = $this->connection();
        $tmp = storage_path('app/private/tmp-export-'.uniqid());
        File::ensureDirectoryExists($tmp);
        File::ensureDirectoryExists(dirname($zipPath));

        try {
            $dbFile = $conn['driver'] === 'sqlite' ? "{$tmp}/database.sqlite" : "{$tmp}/database.sql";
            $conn['driver'] === 'sqlite' ? $this->copySqlite($conn, $dbFile) : $this->dumpMysql($conn, $dbFile);

            $manifest = [
                'format' => self::FORMAT,
                'version' => 1,
                'created_at' => now()->toIso8601String(),
                'app_url' => config('app.url'),
                'driver' => $conn['driver'] === 'mariadb' ? 'mysql' : $conn['driver'],
                'last_migration' => DB::table('migrations')->orderByDesc('id')->value('migration'),
                'counts' => $this->counts(),
                'files' => 0,
            ];

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException("Không tạo được file {$zipPath}");
            }
            $zip->addFile($dbFile, basename($dbFile));
            foreach ($withFiles ? self::fileRoots() : [] as $prefix => $root) {
                if (! is_dir($root)) {
                    continue;
                }
                foreach (File::allFiles($root) as $f) {
                    if ($f->getFilename() === '.gitignore') {
                        continue;
                    }
                    $zip->addFile($f->getPathname(), "files/{$prefix}/".str_replace('\\', '/', $f->getRelativePathname()));
                    $manifest['files']++;
                }
            }
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $zip->close();
        } finally {
            File::deleteDirectory($tmp);
        }

        return ['path' => $zipPath, 'manifest' => $manifest];
    }

    /**
     * Thư mục file được đóng gói: video/ảnh công khai (storage/app/public) và Thư viện file riêng tư
     * (storage/app/private/media). File đã nằm trên R2 không đóng gói: dữ liệu giữ nguyên link/đường dẫn R2.
     *
     * @return array<string, string> tiền tố trong gói => thư mục trên máy
     */
    public static function fileRoots(): array
    {
        return ['public' => storage_path('app/public'), 'private/media' => storage_path('app/private/media')];
    }

    /** Đọc manifest để xem trước, không thay đổi gì. */
    public function inspect(string $zipPath): array
    {
        $zip = new ZipArchive;
        if (! is_file($zipPath) || $zip->open($zipPath) !== true) {
            throw new \RuntimeException("Không mở được gói: {$zipPath}");
        }
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        if (($manifest['format'] ?? null) !== self::FORMAT) {
            throw new \RuntimeException('File không phải gói dữ liệu MKT-AGENT (thiếu manifest.json hợp lệ).');
        }

        return $manifest;
    }

    /**
     * GHI ĐÈ database hiện tại bằng dữ liệu trong gói và chép file tải lên (file trùng tên bị thay, file khác giữ nguyên).
     *
     * @return array{manifest: array, files: int, secrets_cleared: list<string>}
     */
    public function import(string $zipPath, bool $withFiles = true): array
    {
        $manifest = $this->inspect($zipPath);
        $conn = $this->connection();
        $driver = $conn['driver'] === 'mariadb' ? 'mysql' : $conn['driver'];
        if ($manifest['driver'] !== $driver) {
            throw new \RuntimeException("Gói tạo từ database {$manifest['driver']}, máy này dùng {$driver}: không nhập trực tiếp được.");
        }

        $tmp = storage_path('app/private/tmp-import-'.uniqid());
        File::ensureDirectoryExists($tmp);
        try {
            $zip = new ZipArchive;
            $zip->open($zipPath);
            $this->extractSafely($zip, $tmp);
            $zip->close();

            if ($driver === 'sqlite') {
                $this->restoreSqlite($conn, "{$tmp}/database.sqlite");
            } else {
                $this->restoreMysql($conn, "{$tmp}/database.sql");
            }

            $files = 0;
            foreach ($withFiles ? self::fileRoots() : [] as $prefix => $target) {
                if (! is_dir("{$tmp}/files/{$prefix}")) {
                    continue; // gói cũ chỉ có files/public
                }
                foreach (File::allFiles("{$tmp}/files/{$prefix}") as $f) {
                    $dest = $target.'/'.$f->getRelativePathname();
                    File::ensureDirectoryExists(dirname($dest));
                    File::copy($f->getPathname(), $dest);
                    $files++;
                }
            }
        } finally {
            File::deleteDirectory($tmp);
        }

        return ['manifest' => $manifest, 'files' => $files, 'secrets_cleared' => $this->clearUnreadableSecrets()];
    }

    /**
     * API key / token được mã hóa bằng APP_KEY của máy xuất. Production dùng APP_KEY khác thì không giải mã được:
     * xóa để Admin nhập lại thay vì để app lỗi khi dùng.
     *
     * @return list<string>
     */
    public function clearUnreadableSecrets(): array
    {
        $cleared = [];
        foreach (self::SECRETS as [$table, $column, $last4]) {
            if (! DB::getSchemaBuilder()->hasColumn($table, $column)) {
                continue;
            }
            foreach (DB::table($table)->whereNotNull($column)->get(['id', $column]) as $row) {
                try {
                    Crypt::decryptString($row->{$column});
                } catch (\Throwable) {
                    DB::table($table)->where('id', $row->id)->update([$column => null, $last4 => null]);
                    $cleared[] = "{$table}#{$row->id}.{$column}";
                }
            }
        }

        return $cleared;
    }

    private function counts(): array
    {
        $out = [];
        foreach (['organizations', 'users', 'campaigns', 'tasks', 'video_projects', 'social_posts', 'ai_runs', 'knowledge_docs', 'media_assets', 'leads'] as $t) {
            $out[$t] = DB::getSchemaBuilder()->hasTable($t) ? DB::table($t)->count() : 0;
        }

        return $out;
    }

    private function connection(): array
    {
        return config('database.connections.'.config('database.default'));
    }

    /** Giải nén, chặn đường dẫn kiểu "../" thoát khỏi thư mục tạm. */
    private function extractSafely(ZipArchive $zip, string $dir): void
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', $zip->getNameIndex($i));
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            if (str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('/^[A-Za-z]:/', $name)) {
                throw new \RuntimeException("Gói chứa đường dẫn không hợp lệ: {$name}");
            }
            if (! in_array($name, ['manifest.json', 'database.sql', 'database.sqlite'], true) && ! str_starts_with($name, 'files/public/') && ! str_starts_with($name, 'files/private/media/')) {
                continue; // bỏ qua file lạ
            }
            File::ensureDirectoryExists(dirname("{$dir}/{$name}"));
            $in = $zip->getStream($zip->getNameIndex($i));
            $out = fopen("{$dir}/{$name}", 'wb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
        }
    }

    private function dumpMysql(array $c, string $file): void
    {
        $args = [config('backup.mysqldump'), '--single-transaction', '--quick', '--routines', '--no-tablespaces',
            '--default-character-set=utf8mb4', '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username']];
        foreach (self::SKIP_TABLES as $t) {
            $args[] = "--ignore-table={$c['database']}.{$t}";
        }
        $args[] = '--result-file='.$file;
        $args[] = $c['database'];
        $p = new Process($args, null, ['MYSQL_PWD' => (string) $c['password']], null, config('backup.timeout'));
        $p->run();
        if (! $p->isSuccessful() || ! is_file($file) || filesize($file) === 0) {
            throw new \RuntimeException(trim($p->getErrorOutput()) ?: 'mysqldump không tạo được file (kiểm tra BACKUP_MYSQLDUMP).');
        }
    }

    private function restoreMysql(array $c, string $file): void
    {
        if (! is_file($file)) {
            throw new \RuntimeException('Gói thiếu database.sql');
        }
        // Xóa các bảng hiện có (trừ hàng đợi / cache / phiên) để gói thay thế hoàn toàn, migrate sau đó không bị trùng bảng
        // Chỉ liệt kê bảng của đúng database này (SHOW FULL TABLES), không quét information_schema của mọi database:
        // MariaDB của XAMPP có thể sập khi gặp bảng hỏng ở database khác.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = array_values((array) $row)[0];
            if (! in_array($table, self::SKIP_TABLES, true)) {
                DB::statement('DROP TABLE `'.str_replace('`', '``', $table).'`');
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $p = new Process([config('backup.mysql'), '--default-character-set=utf8mb4', '--host='.$c['host'], '--port='.$c['port'],
            '--user='.$c['username'], $c['database']], null, ['MYSQL_PWD' => (string) $c['password']], fopen($file, 'rb'), config('backup.timeout'));
        $p->run();
        if (! $p->isSuccessful()) {
            throw new \RuntimeException('Nhập database thất bại: '.(trim($p->getErrorOutput()) ?: 'kiểm tra BACKUP_MYSQL'));
        }
        DB::purge();
    }

    private function copySqlite(array $c, string $file): void
    {
        DB::statement('VACUUM INTO '.DB::getPdo()->quote($file)); // bản chụp nhất quán kể cả khi app đang chạy
        $pdo = new \PDO('sqlite:'.$file);
        foreach (self::SKIP_TABLES as $t) {
            @$pdo->exec("DELETE FROM \"{$t}\"");
        }
        $pdo = null;
    }

    private function restoreSqlite(array $c, string $file): void
    {
        if (! is_file($file)) {
            throw new \RuntimeException('Gói thiếu database.sqlite');
        }
        DB::disconnect();
        copy($file, $c['database']);
        DB::purge();
    }
}
