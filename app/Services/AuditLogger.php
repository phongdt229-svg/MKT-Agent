<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /** Khóa bị loại khỏi metadata để không bao giờ ghi secret vào log. */
    private const SENSITIVE_KEYS = ['api_key', 'password', 'token', 'secret', 'authorization', 'remember_token'];

    public static function log(string $action, ?Model $subject = null, array $metadata = [], ?int $organizationId = null): AuditLog
    {
        $user = Auth::user();

        return AuditLog::withoutGlobalScopes()->create([
            'organization_id' => $organizationId ?? $subject?->organization_id ?? $user?->organization_id,
            'actor_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'ip' => app()->runningInConsole() ? null : Request::ip(),
            'metadata' => self::sanitize($metadata),
        ]);
    }

    public static function sanitize(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $clean[$key] = '[REDACTED]';

                continue;
            }
            $clean[$key] = is_array($value) ? self::sanitize($value) : $value;
        }

        return $clean;
    }

    private static function isSensitive(string $key): bool
    {
        $key = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}
