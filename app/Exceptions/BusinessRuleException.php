<?php

namespace App\Exceptions;

use RuntimeException;

/** Vi phạm quy tắc nghiệp vụ: hiển thị an toàn cho người dùng (HTTP 422). */
class BusinessRuleException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'BUSINESS_RULE_VIOLATION',
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }
}
