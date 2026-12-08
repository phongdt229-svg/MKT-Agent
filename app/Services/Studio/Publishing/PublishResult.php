<?php

namespace App\Services\Studio\Publishing;

final class PublishResult
{
    public function __construct(
        public readonly string $postId,
        public readonly ?string $url,
    ) {}
}
