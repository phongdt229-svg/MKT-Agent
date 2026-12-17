<?php

namespace App\Console\Commands;

use App\Models\VideoProject;
use App\Support\VideoStorage;
use Illuminate\Console\Command;
use League\Flysystem\FileAttributes;

/**
 * Chỉ giữ file video trong N ngày gần nhất (VIDEO_RETENTION_DAYS, mặc định và tối đa 30) trên kho lưu trữ video (R2 hoặc ổ cứng).
 * Xóa file cảnh / video đã ghép cũ hơn N ngày; kịch bản, caption, lịch sử, số liệu vẫn giữ.
 * Không đụng video đang làm phim / chờ duyệt / đã hẹn giờ / đang đăng / chờ đăng tay (cần file để duyệt và đăng).
 */
class PruneOldVideos extends Command
{
    protected $signature = 'video:prune {--days= : Số ngày giữ lại (mặc định theo VIDEO_RETENTION_DAYS)} {--dry-run : Chỉ liệt kê, không xóa}';

    protected $description = 'Xóa file video cũ hơn N ngày trên kho lưu trữ video, chỉ giữ N ngày gần nhất';

    /** Trạng thái còn cần file video → không xóa (đang làm phim, chờ duyệt, đã hẹn giờ, đang đăng, chờ đăng tay). */
    public const KEEP_STATUSES = ['rendering', 'pending_approval', 'scheduled', 'publishing', 'awaiting_manual'];

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('studio.retention_days', 30));
        if ($days <= 0) {
            $this->info('Tự xóa video đang tắt (VIDEO_RETENTION_DAYS=0).');

            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days)->getTimestamp();
        $disk = VideoStorage::disk();

        // Gom file cũ theo video: studio/{id}-{mã}/... (mới) hoặc studio/{id}/... (cũ)
        $old = [];
        foreach ($disk->getDriver()->listContents('studio', true) as $item) {
            if (! $item instanceof FileAttributes || ! preg_match('#^studio/(\d+)(?:-[0-9a-f]{12})?/#', $item->path(), $m)) {
                continue;
            }
            $modified = $item->lastModified() ?? $disk->lastModified($item->path());
            if ($modified < $cutoff) {
                $old[(int) $m[1]][] = ['path' => $item->path(), 'size' => (int) ($item->fileSize() ?? 0)];
            }
        }

        $projects = VideoProject::withoutGlobalScopes()->whereIn('id', array_keys($old))->get()->keyBy('id');
        $stats = ['videos' => 0, 'files' => 0, 'bytes' => 0, 'kept' => 0];
        ksort($old);
        foreach ($old as $id => $files) {
            $project = $projects->get($id);
            if ($project && in_array($project->status, self::KEEP_STATUSES, true)) {
                $stats['kept']++;
                $this->line("Bỏ qua video #{$id} (".(VideoProject::STATUSES[$project->status] ?? $project->status).')');

                continue;
            }
            $bytes = array_sum(array_column($files, 'size'));
            $this->line(sprintf('Video #%d %s: %d file · %s MB', $id, $project ? '“'.\Illuminate\Support\Str::limit($project->title, 50).'”' : '(đã xóa khỏi hệ thống)', count($files), round($bytes / 1048576, 1)));
            $stats['videos']++;
            $stats['files'] += count($files);
            $stats['bytes'] += $bytes;
            if ($dry) {
                continue;
            }
            $paths = array_column($files, 'path');
            $disk->delete($paths);
            if ($project) {
                $this->markPruned($project, $paths);
            }
        }

        if (! $dry && $stats['files']) {
            \App\Support\CloudUsage::forget();
        }
        $summary = sprintf('%d video · %d file · %s MB', $stats['videos'], $stats['files'], round($stats['bytes'] / 1048576, 1));
        $this->info(($dry ? '[Xem trước] Sẽ xóa ' : 'Đã xóa ').$summary." (cũ hơn {$days} ngày).".($stats['kept'] ? " Giữ lại {$stats['kept']} video đang chờ duyệt / chờ đăng." : ''));

        return self::SUCCESS;
    }

    /** Ghi nhận file đã xóa để trang video báo rõ thay vì hiện trình phát hỏng. */
    private function markPruned(VideoProject $project, array $paths): void
    {
        $state = $project->video_clips ?? [];
        $deleted = array_flip($paths);
        $changed = false;
        foreach ($state['clips'] ?? [] as $i => $clip) {
            if (isset($clip['path'], $deleted[$clip['path']])) {
                $state['clips'][$i]['status'] = 'pruned';
                $changed = true;
            }
        }
        $final = VideoStorage::pathForUrl($project->video_url);
        if ($final && isset($deleted[$final])) {
            $state['video_pruned_at'] = now()->toIso8601String();
            $changed = true;
        }
        if ($changed) {
            $project->forceFill(['video_clips' => $state])->saveQuietly();
        }
    }
}
