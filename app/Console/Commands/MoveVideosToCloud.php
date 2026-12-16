<?php

namespace App\Console\Commands;

use App\Models\VideoProject;
use App\Support\VideoStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Chuyển file video cũ đang nằm trên ổ cứng server (disk "public") lên kho đám mây đang cấu hình (VIDEO_STORAGE_DISK),
 * cập nhật link trong dữ liệu. Mặc định giữ file trên server; --delete-local mới xóa (sau khi đã chép và kiểm tra).
 */
class MoveVideosToCloud extends Command
{
    protected $signature = 'video:move-to-cloud {--dry-run : Chỉ liệt kê, không chép / sửa gì} {--delete-local : Xóa file trên server sau khi chép thành công}';

    protected $description = 'Chuyển file video cũ từ ổ cứng server lên kho lưu trữ đám mây (R2/S3)';

    public function handle(): int
    {
        if (! VideoStorage::isCloud()) {
            $this->error('VIDEO_STORAGE_DISK hiện là "'.VideoStorage::diskName().'" (ổ cứng server). Cấu hình R2 và đặt VIDEO_STORAGE_DISK=r2 trước.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $local = Storage::disk('public');
        $prefix = rtrim($local->url(''), '/').'/';
        $stats = ['videos' => 0, 'files' => 0, 'bytes' => 0, 'missing' => 0];
        $moved = []; // đường dẫn cũ → mới (file final có thể vừa là cảnh vừa là video_url)

        $move = function (int $projectId, string $old) use ($local, $dry, &$stats, &$moved): ?string {
            if (isset($moved[$old])) {
                return $moved[$old];
            }
            if (! $local->exists($old)) {
                $stats['missing']++;
                $this->warn("  Không thấy file: {$old}");

                return null;
            }
            $new = preg_match('#^studio/'.$projectId.'/(.+)$#', $old, $m) ? VideoStorage::projectDir($projectId).'/'.$m[1] : $old;
            $size = $local->size($old);
            $this->line("  {$old} → {$new} (".round($size / 1048576, 1).' MB)');
            $stats['files']++;
            $stats['bytes'] += $size;
            if (! $dry) {
                $in = $local->readStream($old);
                VideoStorage::put($new, $in);
                is_resource($in) && fclose($in);
                if (VideoStorage::disk()->size($new) !== $size) {
                    throw new \RuntimeException("Chép {$old} không đủ dung lượng, dừng lại để kiểm tra.");
                }
            }

            return $moved[$old] = $new;
        };

        VideoProject::withoutGlobalScopes()->orderBy('id')->each(function (VideoProject $v) use ($move, $prefix, $dry, &$stats) {
            $state = $v->video_clips;
            $changed = false;
            foreach ($state['clips'] ?? [] as $i => $clip) {
                if (! empty($clip['path']) && str_starts_with((string) ($clip['url'] ?? ''), $prefix)) {
                    if ($new = $move($v->id, $clip['path'])) {
                        $state['clips'][$i]['path'] = $new;
                        $state['clips'][$i]['url'] = VideoStorage::url($new);
                        $changed = true;
                    }
                }
            }
            $url = $v->video_url;
            if ($url && str_starts_with($url, $prefix)) {
                $old = rawurldecode(Str::before(substr($url, strlen($prefix)), '?'));
                if (! str_contains($old, '..') && ($new = $move($v->id, $old))) {
                    $url = VideoStorage::url($new);
                    $changed = true;
                }
            }
            if ($changed) {
                $stats['videos']++;
                $this->info("Video #{$v->id} {$v->title}");
                if (! $dry) {
                    $v->forceFill(['video_clips' => $state, 'video_url' => $url])->saveQuietly();
                }
            }
        });

        if ($this->option('delete-local')) {
            // Chỉ xóa file đã có bản sao cùng dung lượng trên kho đám mây (an toàn khi chạy lại nhiều lần)
            [$deleted, $freed] = [0, 0];
            foreach ($local->allFiles('studio') as $old) {
                $new = preg_match('#^studio/(\d+)/(.+)$#', $old, $m) ? VideoStorage::projectDir((int) $m[1]).'/'.$m[2] : $old;
                $size = $local->size($old);
                if (VideoStorage::exists($new) && VideoStorage::disk()->size($new) === $size) {
                    $deleted++;
                    $freed += $size;
                    $dry || $local->delete($old);
                }
            }
            $this->info(($dry ? '[Xem trước] Sẽ xóa ' : 'Đã xóa ')."{$deleted} file trên server, giải phóng ".round($freed / 1048576, 1).' MB.');
        }

        $this->newLine();
        $this->info(($dry ? '[Xem trước] ' : '')."{$stats['videos']} video · {$stats['files']} file · ".round($stats['bytes'] / 1048576, 1).' MB'
            .($stats['missing'] ? " · {$stats['missing']} file không còn trên server" : ''));
        if (! $dry && ! $this->option('delete-local') && $stats['files']) {
            $this->line('File trên server vẫn được giữ. Kiểm tra video phát bình thường rồi chạy lại với --delete-local để giải phóng dung lượng.');
        }

        return self::SUCCESS;
    }
}
