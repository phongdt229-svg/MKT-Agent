<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Nơi lưu file video (cảnh phim, video đã ghép).
 * - Mặc định: ổ cứng server (disk "public").
 * - VIDEO_STORAGE_DISK=r2 (hoặc s3): kho lưu trữ đám mây S3-compatible (Cloudflare R2, AWS S3, Backblaze B2…),
 *   server web gần như không tốn dung lượng; ffmpeg ghép trong thư mục tạm rồi tải file kết quả lên.
 * Video phải có link công khai (R2_PUBLIC_URL) để trình duyệt phát và Facebook tự tải về khi đăng.
 */
class VideoStorage
{
    public static function diskName(): string
    {
        return (string) config('studio.storage_disk', 'public');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    /** Disk là kho đám mây (không có file trên ổ cứng server). */
    public static function isCloud(?string $disk = null): bool
    {
        return in_array(config('filesystems.disks.'.($disk ?? self::diskName()).'.driver'), ['s3'], true);
    }

    /**
     * Thư mục chứa file của một phiên bản video. Có đoạn mã khó đoán (theo APP_KEY) để không ai dò được link
     * video chưa duyệt trên kho công khai.
     */
    public static function dir(int $projectId, int $version): string
    {
        return sprintf('%s/v%d', self::projectDir($projectId), $version);
    }

    public static function projectDir(int $projectId): string
    {
        return sprintf('studio/%d-%s', $projectId, substr(hash_hmac('sha256', 'video-'.$projectId, (string) config('app.key')), 0, 12));
    }

    public static function put(string $path, mixed $contents): void
    {
        self::disk()->put($path, $contents, ['visibility' => 'public', 'ContentType' => self::mime($path)]);
    }

    public static function url(string $path): string
    {
        return self::disk()->url($path);
    }

    public static function exists(string $path): bool
    {
        return self::disk()->exists($path);
    }

    /** Đường dẫn trên disk video ứng với một link video (bỏ ?v=...); link không thuộc disk này → null. */
    public static function pathForUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $prefix = rtrim(self::disk()->url(''), '/').'/';
        if (! str_starts_with($url, $prefix)) {
            return null;
        }
        $relative = rawurldecode(Str::before(substr($url, strlen($prefix)), '?'));

        return $relative === '' || str_contains($relative, '..') ? null : $relative;
    }

    /** Đường dẫn trên ổ cứng server nếu video nằm ở disk cục bộ của app (để upload thẳng lên Facebook); kho đám mây → null. */
    public static function localPathForUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        foreach (array_unique([self::diskName(), 'public']) as $name) {
            if (self::isCloud($name)) {
                continue;
            }
            $disk = Storage::disk($name);
            $prefix = rtrim($disk->url(''), '/').'/';
            if (! str_starts_with($url, $prefix)) {
                continue;
            }
            $relative = rawurldecode(Str::before(substr($url, strlen($prefix)), '?'));
            if ($relative === '' || str_contains($relative, '..')) {
                return null;
            }

            return $disk->exists($relative) ? $disk->path($relative) : null;
        }

        return null;
    }

    /**
     * Chạy ffmpeg cần file trên ổ cứng: tạo thư mục tạm, tải các file cần dùng về, gọi $work(thư mục tạm, [file cục bộ]),
     * rồi luôn xóa thư mục tạm. Disk cục bộ cũng làm trong thư mục tạm để ghép không để lại file rác.
     *
     * @param  list<string>  $paths  đường dẫn trên disk video
     * @param  callable(string, list<string>): mixed  $work
     */
    public static function withLocalFiles(array $paths, callable $work): mixed
    {
        $tmp = storage_path('app/tmp/video-'.Str::random(12));
        @mkdir($tmp, 0775, true);
        try {
            $local = [];
            foreach (array_values($paths) as $i => $path) {
                $file = sprintf('%s/in-%02d.%s', $tmp, $i + 1, pathinfo($path, PATHINFO_EXTENSION) ?: 'mp4');
                $in = self::disk()->readStream($path);
                if (! $in) {
                    throw new \RuntimeException('Không đọc được file '.$path);
                }
                $out = fopen($file, 'wb');
                stream_copy_to_stream($in, $out);
                fclose($out);
                is_resource($in) && fclose($in);
                $local[] = $file;
            }

            return $work($tmp, $local);
        } finally {
            foreach (glob($tmp.'/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
    }

    /** Tải file cục bộ (kết quả ffmpeg) lên disk video. */
    public static function upload(string $localFile, string $path): void
    {
        $in = fopen($localFile, 'rb');
        try {
            self::put($path, $in);
        } finally {
            is_resource($in) && fclose($in);
        }
    }

    /** Kiểm tra kết nối: ghi, đọc lại, lấy link, xóa một file nhỏ. */
    public static function check(): array
    {
        $path = 'studio/_healthcheck/'.Str::random(10).'.txt';
        try {
            self::put($path, 'ok');
            $ok = self::disk()->get($path) === 'ok';
            $url = self::url($path);
            self::disk()->delete($path);

            return ['ok' => $ok, 'message' => $ok ? 'Ghi, đọc và xóa file thử thành công. Link mẫu: '.Str::before($url, '_healthcheck') : 'Đọc lại file thử không khớp.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Không kết nối được kho lưu trữ: '.Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 300)];
        }
    }

    private static function mime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm', 'txt' => 'text/plain',
            default => 'application/octet-stream',
        };
    }
}
