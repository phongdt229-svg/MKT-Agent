<?php

namespace App\Support;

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
     */
    public static function estimate(array $in): array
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

        $inputTokens = self::INPUT_TOKENS_BASE;
        $outputTokens = self::OUTPUT_TOKENS_BASE + self::OUTPUT_TOKENS_PER_SCENE * $scenes;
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
            'input_tokens' => $inputTokens, 'output_tokens' => $outputTokens,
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
