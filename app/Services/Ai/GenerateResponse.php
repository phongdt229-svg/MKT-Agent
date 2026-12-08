<?php

namespace App\Services\Ai;

final class GenerateResponse
{
    public function __construct(
        public readonly string $text,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public readonly ?string $model = null,
        public readonly ?string $stopReason = null,
    ) {}
}
