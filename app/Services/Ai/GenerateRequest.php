<?php

namespace App\Services\Ai;

final class GenerateRequest
{
    public function __construct(
        public readonly string $model,
        public readonly string $system,
        public readonly string $prompt,
        public readonly int $maxTokens = 16000,
        /** Gợi ý cho adapter rằng đầu ra phải là JSON. */
        public readonly bool $expectJson = true,
        /** Loại công việc (plan | video_script): giúp Mock trả về đúng cấu trúc. */
        public readonly string $task = 'plan',
    ) {}
}
