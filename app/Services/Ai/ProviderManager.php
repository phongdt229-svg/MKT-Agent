<?php

namespace App\Services\Ai;

use App\Models\AiProvider;
use App\Services\Ai\Adapters\AnthropicAdapter;
use App\Services\Ai\Adapters\MockAdapter;
use App\Services\Ai\Adapters\OpenAiCompatibleAdapter;
use App\Services\Ai\Adapters\ProviderAdapter;
use App\Services\AuditLogger;

class ProviderManager
{
    public function adapterFor(AiProvider $provider): ProviderAdapter
    {
        return match ($provider->type) {
            'anthropic' => app(AnthropicAdapter::class),
            'openai_compatible' => app(OpenAiCompatibleAdapter::class),
            'mock' => app(MockAdapter::class),
            default => throw new ProviderException("Loại provider không được hỗ trợ: {$provider->type}", 'UNSUPPORTED_PROVIDER'),
        };
    }

    /** PRV-04: kiểm tra kết nối và lưu kết quả. */
    public function test(AiProvider $provider): array
    {
        try {
            $message = $this->adapterFor($provider)->healthCheck($provider);
            $ok = true;
        } catch (ProviderException $e) {
            $message = $e->getMessage();
            $ok = false;
        }

        $provider->forceFill([
            'last_checked_at' => now(),
            'last_check_status' => $ok ? 'ok' : 'failed',
            'last_check_message' => mb_substr($message, 0, 500),
        ])->save();

        AuditLogger::log('provider.tested', $provider, ['ok' => $ok]);

        return ['ok' => $ok, 'message' => $message];
    }

    public static function estimateCost(?string $model, ?int $inputTokens, ?int $outputTokens): ?float
    {
        $price = config("ai.pricing.{$model}");
        if (! $price || $inputTokens === null || $outputTokens === null) {
            return null;
        }

        return round(($inputTokens * $price['input'] + $outputTokens * $price['output']) / 1_000_000, 6);
    }
}
