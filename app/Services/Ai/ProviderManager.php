<?php

namespace App\Services\Ai;

use App\Models\AiRun;

use App\Models\AiProvider;
use App\Services\Ai\Adapters\AnthropicAdapter;
use App\Services\Ai\Adapters\GeminiAdapter;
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
            'gemini' => app(GeminiAdapter::class),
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

    /** Token đã bị tính phí (AI đã trả lời) — ghi cả khi kết quả lỗi định dạng hoặc run bị hủy. */
    public static function usageFields(AiRun $run, ?GenerateResponse $response): array
    {
        if (! $response) {
            return [];
        }

        return [
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
            'estimated_cost' => self::estimateCost($run->model, $response->inputTokens, $response->outputTokens),
        ];
    }

    public static function estimateCost(?string $model, ?int $inputTokens, ?int $outputTokens): ?float
    {
        $price = $model !== null ? (config('ai.pricing')[$model] ?? null) : null; // không dùng dấu chấm: tên model có thể chứa "." (vd. gemini-3.8-flash)
        if (! $price || $inputTokens === null || $outputTokens === null) {
            return null;
        }
        // Giá thay đổi theo ngày (vd. Gemini 3.8 Flash tăng giá từ 01/01/2027)
        foreach ($price['changes'] ?? [] as $from => $newPrice) {
            if (now()->toDateString() >= $from) {
                $price = $newPrice + $price;
            }
        }

        return round(($inputTokens * $price['input'] + $outputTokens * $price['output']) / 1_000_000, 6);
    }
}
