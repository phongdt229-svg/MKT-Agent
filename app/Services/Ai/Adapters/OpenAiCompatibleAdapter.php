<?php

namespace App\Services\Ai\Adapters;

use App\Models\AiProvider;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\GenerateResponse;
use App\Services\Ai\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Adapter cho các provider khác hãng có API dạng /chat/completions
 * (theo nguyên tắc "không phụ thuộc một nhà cung cấp AI").
 */
class OpenAiCompatibleAdapter implements ProviderAdapter
{
    public function generate(AiProvider $provider, GenerateRequest $request): GenerateResponse
    {
        $response = $this->send(fn () => $this->http($provider)->post('/chat/completions', [
            'model' => $request->model,
            'max_tokens' => $request->maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->prompt],
            ],
        ]));

        $data = $response->json();
        $input = data_get($data, 'usage.prompt_tokens');
        $output = data_get($data, 'usage.completion_tokens');
        // Một số provider (vd. Gemini) không tính token "suy nghĩ" vào completion_tokens nhưng vẫn tính phí:
        // phần chênh của total_tokens được cộng vào token đầu ra để ước tính chi phí không bị thiếu.
        $total = data_get($data, 'usage.total_tokens');
        if ($input !== null && $output !== null && $total !== null && $total > $input + $output) {
            $output += $total - $input - $output;
        }

        return new GenerateResponse(
            text: (string) data_get($data, 'choices.0.message.content', ''),
            inputTokens: $input,
            outputTokens: $output,
            model: data_get($data, 'model'),
            stopReason: data_get($data, 'choices.0.finish_reason'),
        );
    }

    public function healthCheck(AiProvider $provider): string
    {
        $response = $this->send(fn () => $this->http($provider)->get('/models'));
        $ids = collect($response->json('data', []))->pluck('id')->take(5)->implode(', ');

        return 'Kết nối thành công.'.($ids ? ' Model khả dụng: '.$ids : '');
    }

    protected function baseUrl(AiProvider $provider): ?string
    {
        return $provider->base_url;
    }

    protected function apiKey(AiProvider $provider): ?string
    {
        return $provider->api_key;
    }

    private function http(AiProvider $provider): PendingRequest
    {
        if (! $base = $this->baseUrl($provider)) {
            throw new ProviderException('Provider chưa có Base URL.', 'MISSING_CONFIGURATION');
        }
        if (! $key = $this->apiKey($provider)) {
            throw new ProviderException('Provider chưa được cấu hình API key.', 'MISSING_CREDENTIAL');
        }

        return Http::baseUrl(rtrim($base, '/'))
            ->withToken($key)
            ->acceptJson()
            ->timeout($provider->timeout_seconds ?: config('ai.timeout'))
            ->retry(config('ai.max_retries'), 1000, fn ($e) => $e instanceof ConnectionException
                || ($e->response?->status() === 429 || $e->response?->serverError()), throw: false);
    }

    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new ProviderException('Không kết nối được tới Provider hoặc quá thời gian chờ.', 'CONNECTION_ERROR', true);
        }

        if ($response->successful()) {
            return $response;
        }

        throw match (true) {
            $response->status() === 401 => new ProviderException('API key không hợp lệ hoặc đã bị thu hồi.', 'AUTHENTICATION_FAILED'),
            $response->status() === 403 => new ProviderException('API key không có quyền truy cập.', 'PERMISSION_DENIED'),
            $response->status() === 404 => new ProviderException('Model hoặc endpoint không tồn tại.', 'NOT_FOUND'),
            $response->status() === 429 => new ProviderException('Provider đang giới hạn tốc độ. Vui lòng thử lại sau.', 'RATE_LIMITED', true),
            default => new ProviderException('Provider trả lỗi (HTTP '.$response->status().').', 'PROVIDER_ERROR', $response->serverError()),
        };
    }
}
