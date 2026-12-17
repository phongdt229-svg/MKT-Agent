<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Support\VideoStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Chuyển file Thư viện (ảnh, video, tài liệu) đang nằm trên ổ cứng server lên kho đám mây đang cấu hình (MEDIA_DISK=r2_media).
 * Chép từng file, so dung lượng, rồi mới đổi disk trong dữ liệu. Mặc định giữ file trên server; --delete-local mới xóa.
 */
class MoveMediaToCloud extends Command
{
    protected $signature = 'media:move-to-cloud {--dry-run : Chỉ liệt kê, không chép / sửa gì} {--delete-local : Xóa file trên server sau khi chép thành công}';

    protected $description = 'Chuyển file Thư viện từ ổ cứng server lên kho lưu trữ đám mây (R2/S3)';

    public function handle(): int
    {
        $target = (string) config('media.disk');
        if (! VideoStorage::isCloud($target)) {
            $this->error('MEDIA_DISK hiện là "'.$target.'" (ổ cứng server). Cấu hình R2 và đặt MEDIA_DISK=r2_media trước.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $deleteLocal = (bool) $this->option('delete-local');
        $cloud = Storage::disk($target);
        $stats = ['files' => 0, 'bytes' => 0, 'missing' => 0, 'deleted' => 0];

        MediaAsset::withoutGlobalScopes()->where('disk', '!=', $target)->orderBy('id')->chunkById(100, function ($assets) use ($cloud, $target, $dry, $deleteLocal, &$stats) {
            foreach ($assets as $asset) {
                if (VideoStorage::isCloud($asset->disk)) {
                    continue; // đã ở kho đám mây khác — không tự chuyển
                }
                $local = Storage::disk($asset->disk);
                if (! $local->exists($asset->path)) {
                    $stats['missing']++;
                    $this->warn("  #{$asset->id} không thấy file: {$asset->path}");

                    continue;
                }
                $size = $local->size($asset->path);
                $this->line(sprintf('  #%d %s (%s MB)', $asset->id, $asset->original_name, round($size / 1048576, 2)));
                $stats['files']++;
                $stats['bytes'] += $size;
                if ($dry) {
                    continue;
                }
                $in = $local->readStream($asset->path);
                $cloud->put($asset->path, $in, ['visibility' => 'private', 'ContentType' => $asset->mime ?: 'application/octet-stream']);
                is_resource($in) && fclose($in);
                if ($cloud->size($asset->path) !== $size) {
                    throw new \RuntimeException("Chép #{$asset->id} không đủ dung lượng, dừng lại để kiểm tra.");
                }
                $oldDisk = $asset->disk;
                $asset->forceFill(['disk' => $target])->saveQuietly();
                if ($deleteLocal) {
                    Storage::disk($oldDisk)->delete($asset->path);
                    $stats['deleted']++;
                }
            }
        });

        // Chạy lại với --delete-local sau khi đã chuyển: xóa bản trên server của file đã có trên kho đám mây cùng dung lượng
        if ($deleteLocal && ! $dry) {
            $local = Storage::disk('local');
            MediaAsset::withoutGlobalScopes()->where('disk', $target)->orderBy('id')->chunkById(200, function ($assets) use ($local, $cloud, &$stats) {
                foreach ($assets as $asset) {
                    if ($local->exists($asset->path) && $cloud->exists($asset->path) && $local->size($asset->path) === $cloud->size($asset->path)) {
                        $local->delete($asset->path);
                        $stats['deleted']++;
                    }
                }
            });
            $this->line("Đã xóa {$stats['deleted']} file trên server (đã có bản trên kho đám mây).");
        }

        $dry || \App\Support\CloudUsage::forget();
        $summary = sprintf('%d file · %s MB', $stats['files'], round($stats['bytes'] / 1048576, 1));
        $this->info(($dry ? '[Xem trước] Sẽ chuyển ' : 'Đã chuyển ').$summary.($stats['missing'] ? " · {$stats['missing']} file không tìm thấy" : '').'.');
        if (! $dry && $stats['files'] && ! $deleteLocal) {
            $this->line('File trên server vẫn được giữ. Kiểm tra Thư viện mở file bình thường rồi chạy lại với --delete-local để giải phóng dung lượng.');
        }

        return self::SUCCESS;
    }
}
