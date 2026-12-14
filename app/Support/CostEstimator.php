<?php

namespace App\Support;

use App\Models\AiRun;
use App\Models\VideoUsage;
use App\Services\Ai\ProviderManager;
use App\Services\Studio\Video\GeminiVideoGenerator;

/**
 * Ước tính chi phí TRƯỚC khi sản xuất: token viết kịch bản + tiền làm phim Gemini theo giây.
 * Không gọi AI, chỉ tính theo bảng giá trong config/ai.php và config/studio.php.
 */
class CostEstimator
{
    /** Token ước tính cho 1 lần viết kịch bản: phần cố định (hướng dẫn, hồ sơ thương hiệu, brief) + phần theo số cảnh. */
    public const INPUT_TOKENS_BASE = 1800;
    public const OUTPUT_TOKENS_BASE = 350;
    public const OUTPUT_TOKENS_PER_SCENE = 220;
    /** Độ dài trung bình 1 cảnh khi video dài hơn 15 giây (kịch bản yêu cầu cảnh 4–12 giây). */
    public const SCENE_SECONDS = 8;

    /**
     * @param  array{videos:int, seconds:int, resolution:string, model:string, script_runs:int, render_runs:int}  $in
     * @param  array{input:int, per_scene:int, runs:int}|null  $calibration  số token thật đo từ các lần viết trước (null = dùng mặc định)
     */
    public static function estimate(array $in, ?array $calibration = null): array
    {
        $videos = max(1, (int) $in['videos']);
        $seconds = max(3, (int) $in['seconds']);
        $scriptRuns = max(1, (int) $in['script_runs']);
        $renderRuns = max(1, (int) $in['render_runs']);
        $scenes = self::scenes($seconds);

        // Thời lượng thực tế được tính tiền: mỗi cảnh bị kẹp trong 3–15 giây như khi làm phim thật.
        $billedSeconds = $scenes === 1
            ? GeminiVideoGenerator::clipSeconds($seconds)
            : array_sum(array_map(fn ($s) => GeminiVideoGenerator::clipSeconds($s), self::split($seconds, $scenes)));

        $inputTokens = $calibration['input'] ?? self::INPUT_TOKENS_BASE;
        $perScene = $calibration['per_scene'] ?? self::OUTPUT_TOKENS_PER_SCENE;
        $outputTokens = self::OUTPUT_TOKENS_BASE + $perScene * $scenes;
        $scriptOnce = (float) (ProviderManager::estimateCost($in['model'], $inputTokens, $outputTokens) ?? 0);
        $rate = GeminiVideoGenerator::ratePerSecond($in['resolution']);
        $renderOnce = round($billedSeconds * $rate, 4);

        $scriptPerVideo = $scriptOnce * $scriptRuns;
        $videoPerVideo = $renderOnce * $renderRuns;
        $perVideo = $scriptPerVideo + $videoPerVideo;

        $cfg = config('studio.video.gemini');
        $warnings = [];
        if ($billedSeconds > $cfg['max_seconds']) {
            $warnings[] = "Mỗi video {$billedSeconds} giây vượt giới hạn GEMINI_VIDEO_MAX_SECONDS ({$cfg['max_seconds']} giây): hệ thống sẽ từ chối làm phim.";
        }
        if ($renderOnce > $cfg['max_usd_per_video']) {
            $warnings[] = sprintf('Mỗi lần làm phim ≈ $%.2f vượt giới hạn GEMINI_VIDEO_MAX_USD ($%.2f): hệ thống sẽ từ chối làm phim.', $renderOnce, $cfg['max_usd_per_video']);
        }

        return [
            'videos' => $videos, 'seconds' => $seconds, 'billed_seconds' => $billedSeconds, 'scenes' => $scenes,
            'resolution' => $in['resolution'], 'model' => $in['model'], 'rate' => $rate,
            'script_runs' => $scriptRuns, 'render_runs' => $renderRuns,
            'input_tokens' => $inputTokens, 'output_tokens' => $outputTokens, 'per_scene_tokens' => $perScene,
            'calibrated_runs' => $calibration['runs'] ?? 0,
            'tokens_total' => ($inputTokens + $outputTokens) * $scriptRuns * $videos,
            'script_once' => round($scriptOnce, 6),
            'render_once' => $renderOnce,
            'script_per_video' => round($scriptPerVideo, 6),
            'video_per_video' => round($videoPerVideo, 4),
            'per_video' => round($perVideo, 4),
            'script_total' => round($scriptPerVideo * $videos, 6),
            'video_total' => round($videoPerVideo * $videos, 4),
            'total' => round($perVideo * $videos, 4),
            'warnings' => $warnings,
        ];
    }

    /** Cần ít nhất chừng này lần viết thật mới dùng số đo thay cho mặc định. */
    public const MIN_CALIBRATION_RUNS = 3;

    /**
     * Số token thật của các lần AI viết kịch bản gần đây (90 ngày, bỏ Mock): token vào trung bình
     * và token ra trung bình cho mỗi cảnh. Null nếu chưa đủ dữ liệu.
     *
     * @return array{input:int, per_scene:int, runs:int}|null
     */
    public static function calibration(int $organizationId, ?string $model = null): ?array
    {
        $runs = AiRun::withoutGlobalScopes()->with('videoProject:id,duration_seconds,script')
            ->where('organization_id', $organizationId)
            ->whereIn('type', ['video_script', 'video_script_revision'])
            ->where('status', 'succeeded')->whereNotNull('video_project_id')
            ->where('model', '!=', 'mock')->when($model, fn ($q) => $q->where('model', $model))
            ->where('created_at', '>=', now()->subDays(90))
            ->where('output_tokens', '>', 0)
            ->latest('id')->limit(200)->get();
        $samples = $runs->filter(fn ($r) => $r->videoProject)->map(function ($r) {
            $scenes = count($r->videoProject->script['scenes'] ?? []) ?: self::scenes((int) $r->videoProject->duration_seconds);

            return ['input' => (int) $r->input_tokens, 'per_scene' => max(50, ((int) $r->output_tokens - self::OUTPUT_TOKENS_BASE) / max(1, $scenes))];
        });
        if ($samples->count() < self::MIN_CALIBRATION_RUNS) {
            return null;
        }

        return ['input' => (int) round($samples->avg('input')), 'per_scene' => (int) round($samples->avg('per_scene')), 'runs' => $samples->count()];
    }

    /** Đã làm phim Gemini trong 90 ngày theo độ phân giải (giây, số cảnh, tiền); null nếu chưa làm lần nào. */
    public static function actualVideoRate(int $organizationId): ?array
    {
        $rows = VideoUsage::withoutGlobalScopes()->where('organization_id', $organizationId)->where('provider', 'gemini')
            ->where('created_at', '>=', now()->subDays(90))->where('seconds', '>', 0)
            ->selectRaw('resolution, sum(cost_usd) as cost, sum(seconds) as seconds, count(*) as clips')
            ->groupBy('resolution')->get();

        return $rows->isEmpty() ? null : $rows->mapWithKeys(fn ($r) => [$r->resolution => [
            'cost' => round((float) $r->cost, 4), 'seconds' => (int) $r->seconds, 'clips' => (int) $r->clips,
        ]])->all();
    }

    /** Số cảnh: video ≤ 15 giây = 1 cảnh; dài hơn chia cảnh ~8 giây (2 phút ≈ 15 cảnh). */
    public static function scenes(int $seconds): int
    {
        return $seconds <= 15 ? 1 : (int) ceil($seconds / self::SCENE_SECONDS);
    }

    /** Chia đều thời lượng cho các cảnh (giây nguyên). */
    private static function split(int $seconds, int $scenes): array
    {
        $base = intdiv($seconds, $scenes);
        $extra = $seconds % $scenes;

        return array_map(fn ($i) => $base + ($i < $extra ? 1 : 0), range(0, $scenes - 1));
    }

    /** Các model viết có giá (bỏ mock). */
    public static function models(): array
    {
        return array_values(array_filter(array_keys(config('ai.pricing')), fn ($m) => $m !== 'mock'));
    }
}
