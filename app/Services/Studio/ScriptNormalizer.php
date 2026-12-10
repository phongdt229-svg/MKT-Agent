<?php

namespace App\Services\Studio;

use App\Services\Ai\PlanNormalizer;
use App\Services\Ai\ProviderException;

/**
 * Chuẩn hóa kịch bản video do AI (hoặc người) tạo. Không tin tưởng đầu ra: ép kiểu, cắt độ dài.
 */
class ScriptNormalizer
{
    public static function fromText(string $text): array
    {
        $data = PlanNormalizer::decode($text);
        if (! is_array($data)) {
            throw new ProviderException('AI trả về kịch bản không đúng định dạng JSON.', 'INVALID_OUTPUT');
        }

        return self::normalize($data);
    }

    public static function normalize(array $data): array
    {
        $scenes = [];
        foreach (array_slice((array) ($data['scenes'] ?? []), 0, config('studio.max_scenes', 12)) as $scene) {
            if (! is_array($scene)) {
                continue;
            }
            $visual = self::str($scene['visual'] ?? '', 1000);
            $voice = self::str($scene['voiceover'] ?? '', 1000);
            if ($visual === '' && $voice === '') {
                continue;
            }
            $scenes[] = [
                'duration_seconds' => max(2, min(15, (int) ($scene['duration_seconds'] ?? 5))),
                'visual' => $visual,
                'video_prompt' => self::str($scene['video_prompt'] ?? '', 1500) ?: $visual,
                'voiceover' => $voice,
                'on_screen_text' => self::str($scene['on_screen_text'] ?? '', 200),
            ];
        }

        if ($scenes === []) {
            throw new ProviderException('Kịch bản không có cảnh quay hợp lệ nào.', 'INVALID_OUTPUT');
        }

        $caption = self::str($data['caption'] ?? '', 2200);
        if ($caption === '') {
            throw new ProviderException('Kịch bản thiếu caption đăng fanpage.', 'INVALID_OUTPUT');
        }

        return [
            'title' => self::str($data['title'] ?? '', 200),
            'logline' => self::str($data['logline'] ?? '', 500),
            'scenes' => $scenes,
            'music' => self::str($data['music'] ?? '', 300),
            'call_to_action' => self::str($data['call_to_action'] ?? '', 300),
            'caption' => $caption,
            'hashtags' => self::hashtags($data['hashtags'] ?? []),
            'notes' => array_values(array_filter(array_map(fn ($n) => self::str($n, 500), array_slice((array) ($data['notes'] ?? []), 0, 10)))),
        ];
    }

    /** @return list<string> */
    public static function hashtags(mixed $tags): array
    {
        if (is_string($tags)) {
            $tags = preg_split('/[\s,]+/u', $tags);
        }
        $out = [];
        foreach ((array) $tags as $tag) {
            $tag = preg_replace('/[^\p{L}\p{N}_]/u', '', (string) $tag);
            if ($tag !== '' && $tag !== null) {
                $out[] = '#'.mb_substr($tag, 0, 50);
            }
        }

        return array_slice(array_values(array_unique($out)), 0, 15);
    }

    public static function totalDuration(array $script): int
    {
        return array_sum(array_column($script['scenes'] ?? [], 'duration_seconds'));
    }

    private static function str(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }

    /**
     * Video ngắn (≤ 15 giây) chỉ có 1 cảnh: giữ cảnh đầu và đặt đúng thời lượng đã chọn,
     * kể cả khi AI viết dư cảnh (tránh làm phim dài hơn / tốn hơn người dùng đã chọn).
     */
    public static function fitShortClip(array $script, int $duration): array
    {
        if ($duration > 15 || empty($script['scenes'])) {
            return $script;
        }
        $script['scenes'] = [array_merge($script['scenes'][0], ['duration_seconds' => max(2, $duration)])];

        return $script;
    }
}
