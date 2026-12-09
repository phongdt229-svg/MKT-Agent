<?php

namespace App\Services\Ai;

/** Chuẩn hóa kết quả nhiệm vụ do Agent trả về. Không tin tưởng đầu ra. */
class DeliverableNormalizer
{
    public static function fromText(string $text): array
    {
        $data = PlanNormalizer::decode($text);
        if (! is_array($data)) {
            throw new ProviderException('Agent trả về kết quả không đúng định dạng JSON.', 'INVALID_OUTPUT');
        }

        return self::normalize($data);
    }

    public static function normalize(array $data): array
    {
        $deliverable = self::str($data['deliverable'] ?? '', 60000);
        if ($deliverable === '') {
            throw new ProviderException('Agent không trả về nội dung kết quả.', 'INVALID_OUTPUT');
        }

        return [
            'summary' => self::str($data['summary'] ?? '', 1000) ?: mb_substr(strip_tags($deliverable), 0, 200),
            'deliverable' => $deliverable,
            'checklist' => self::list($data['checklist'] ?? []),
            'assumptions' => self::list($data['assumptions'] ?? []),
            'questions' => self::list($data['questions'] ?? []),
        ];
    }

    private static function list(mixed $items): array
    {
        return array_values(array_filter(array_map(fn ($v) => self::str($v, 500), array_slice((array) $items, 0, 15))));
    }

    private static function str(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }
}
