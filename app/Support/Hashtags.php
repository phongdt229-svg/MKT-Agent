<?php

namespace App\Support;

class Hashtags
{
    /**
     * Nối hashtag vào cuối nội dung đăng, bỏ những hashtag đã có sẵn trong nội dung
     * (AI hay viết luôn hashtag vào caption) để bài trên fanpage không bị lặp.
     *
     * @param  list<string>|null  $tags
     */
    public static function append(?string $text, ?array $tags): string
    {
        return trim(trim((string) $text)."\n\n".implode(' ', self::missing($text, $tags)));
    }

    /**
     * Các hashtag chưa xuất hiện trong nội dung (không phân biệt hoa thường).
     *
     * @param  list<string>|null  $tags
     * @return list<string>
     */
    public static function missing(?string $text, ?array $tags): array
    {
        $text = (string) $text;

        return collect($tags ?? [])
            ->filter(fn ($t) => is_string($t) && trim($t) !== '')
            ->map(fn ($t) => trim($t))
            ->reject(fn ($t) => preg_match('/(?<![\p{L}\p{N}_])'.preg_quote($t, '/').'(?![\p{L}\p{N}_])/iu', $text) === 1)
            ->unique(fn ($t) => mb_strtolower($t))
            ->values()->all();
    }
}
