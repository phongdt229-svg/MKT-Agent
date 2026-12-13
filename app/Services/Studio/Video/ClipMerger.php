<?php

namespace App\Services\Studio\Video;

use App\Models\VideoProject;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Ghép clip do người dùng tự upload (Google Flow, CapCut, điện thoại…). Các clip thường khác độ phân giải,
 * fps, codec, có/không có tiếng → chuẩn hóa từng clip về 1280×720 · 30fps · H.264/AAC (thêm khoảng lặng nếu thiếu tiếng)
 * rồi mới nối, tránh lỗi "-c copy" khi định dạng không đồng nhất.
 */
class ClipMerger
{
    private const VF = 'scale=1280:720:force_original_aspect_ratio=decrease,pad=1280:720:(ow-iw)/2:(oh-ih)/2,setsar=1';

    /** @return array{0: ?string, 1: ?string} [url file cuối | null, ghi chú] */
    public static function normalizeAndMerge(VideoProject $project, array $state): array
    {
        $disk = Storage::disk('public');
        $clips = array_values($state['clips']);
        if (count($clips) === 1) {
            return [$clips[0]['url'], null]; // 1 clip: dùng nguyên file (Facebook nhận MP4/MOV/WEBM)
        }

        $ffmpeg = config('studio.video.ffmpeg');
        if (! GeminiVideoGenerator::ffmpegAvailable($ffmpeg)) {
            return [null, 'Chưa cài ffmpeg nên chưa ghép được thành 1 file. Các cảnh vẫn xem được lần lượt; cài ffmpeg (FFMPEG_PATH) rồi bấm "Ghép & gửi duyệt" lại.'];
        }

        $dir = sprintf('studio/%d/v%d', $project->id, $state['version']);
        $list = [];
        foreach ($clips as $i => $clip) {
            $out = sprintf('%s/norm-%02d.mp4', $dir, $i + 1);
            $error = self::normalize($ffmpeg, $disk->path($clip['path']), $disk->path($out));
            if ($error !== null) {
                return [null, 'Không chuẩn hóa được clip cảnh '.($i + 1).': '.$error];
            }
            $list[] = "file '".str_replace("'", "'\\''", str_replace('\\', '/', $disk->path($out)))."'";
        }
        $disk->put("{$dir}/list.txt", implode("\n", $list));
        $p = new Process([$ffmpeg, '-y', '-f', 'concat', '-safe', '0', '-i', $disk->path("{$dir}/list.txt"), '-c', 'copy', '-movflags', '+faststart', $disk->path("{$dir}/final.mp4")]);
        $p->setTimeout(300);
        $p->run();
        foreach (array_keys($clips) as $i) {
            $disk->delete(sprintf('%s/norm-%02d.mp4', $dir, $i + 1));
        }
        if (! $p->isSuccessful() || ! $disk->exists("{$dir}/final.mp4")) {
            return [null, 'ffmpeg ghép video thất bại: '.mb_substr(trim($p->getErrorOutput()), -300)];
        }

        return [$disk->url("{$dir}/final.mp4").'?v='.time(), null];
    }

    private static function normalize(string $ffmpeg, string $in, string $out): ?string
    {
        $encode = ['-vf', self::VF, '-r', '30', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-ar', '44100', '-ac', '2'];
        $args = self::hasAudio($in)
            ? array_merge([$ffmpeg, '-y', '-i', $in, '-map', '0:v:0', '-map', '0:a:0'], $encode, [$out])
            : array_merge([$ffmpeg, '-y', '-i', $in, '-f', 'lavfi', '-i', 'anullsrc=channel_layout=stereo:sample_rate=44100', '-map', '0:v:0', '-map', '1:a:0'], $encode, ['-shortest', $out]);
        $p = new Process($args);
        $p->setTimeout(300);
        $p->run();

        return $p->isSuccessful() && is_file($out) ? null : mb_substr(trim($p->getErrorOutput()), -300);
    }

    private static function hasAudio(string $file): bool
    {
        try {
            $p = new Process([config('studio.video.ffprobe', 'ffprobe'), '-v', 'error', '-select_streams', 'a', '-show_entries', 'stream=index', '-of', 'csv=p=0', $file]);
            $p->setTimeout(20);
            $p->run();

            return $p->isSuccessful() && trim($p->getOutput()) !== '';
        } catch (\Throwable) {
            return false;
        }
    }
}
