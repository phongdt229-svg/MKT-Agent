<?php

namespace App\Services\Studio\Video;

final class VideoResult
{
    private function __construct(
        public readonly string $status, // processing | succeeded | failed
        public readonly ?string $url = null,
        public readonly bool $isMock = false,
        public readonly ?string $error = null,
    ) {}

    public static function processing(): self
    {
        return new self('processing');
    }

    /** $url null với dịch vụ thật nghĩa là chưa có file ghép — xem từng cảnh trong video_clips. */
    public static function succeeded(?string $url, bool $isMock = false): self
    {
        return new self('succeeded', $url, $isMock);
    }

    public static function failed(string $error): self
    {
        return new self('failed', error: $error);
    }
}
