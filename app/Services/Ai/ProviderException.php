<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Lỗi Provider đã được chuẩn hóa. Message luôn an toàn để hiển thị
 * (không chứa API key, header hay stack trace).
 */
class ProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'PROVIDER_ERROR',
        public readonly bool $retryable = false,
    ) {
        parent::__construct($message);
    }
}
