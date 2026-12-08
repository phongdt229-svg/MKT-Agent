<?php

namespace App\Services\Ai\Adapters;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\AiProvider;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\GenerateResponse;
use App\Services\Ai\ProviderException;
use GuzzleHttp\Client as GuzzleClient;
use Throwable;

/**
 * Adapter cho Claude qua SDK chính thức anthropic-ai/sdk.
 * API key được giải mã ở backend và chỉ đưa vào client, không vào prompt/log.
 */
class AnthropicAdapter implements ProviderAdapter
{
    public function generate(AiProvider $provider, GenerateRequest $request): GenerateResponse
    {
        $client = $this->client($provider);

        try {
            // Fallback phía server khi model từ chối yêu cầu (refusal).
            $message = $client->beta->messages->create(
                model: $request->model,
                maxTokens: $request->maxTokens,
                system: $request->system,
                messages: [['role' => 'user', 'content' => $request->prompt]],
                outputConfig: ['effort' => 'medium'],
                betas: ['server-side-fallback-2026-07-01'],
                fallbacks: 'default',
            );
        } catch (Throwable $e) {
            throw $this->normalize($e);
        }

        if ($message->stopReason === 'refusal') {
            throw new ProviderException('Model từ chối xử lý yêu cầu này. Vui lòng điều chỉnh nội dung mục tiêu.', 'MODEL_REFUSAL');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new ProviderException('Kết quả bị cắt do vượt giới hạn token đầu ra.', 'MAX_TOKENS');
        }

        $text = '';
        foreach ($message->content as $block) {
            if (($block->type ?? null) === 'text') {
                $text .= $block->text;
            }
        }

        return new GenerateResponse(
            text: $text,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            model: (string) $message->model,
            stopReason: $message->stopReason,
        );
    }

    public function healthCheck(AiProvider $provider): string
    {
        try {
            $page = $this->client($provider)->models->list(limit: 20);
            $ids = array_map(fn ($m) => $m->id, $page->getItems());
        } catch (Throwable $e) {
            throw $this->normalize($e);
        }

        return 'Kết nối thành công. Model khả dụng: '.implode(', ', array_slice($ids, 0, 5));
    }

    private function client(AiProvider $provider): Client
    {
        if (! $provider->api_key) {
            throw new ProviderException('Provider chưa được cấu hình API key.', 'MISSING_CREDENTIAL');
        }

        return new Client(
            apiKey: $provider->api_key,
            baseUrl: $provider->base_url ?: null,
            requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => (float) ($provider->timeout_seconds ?: config('ai.timeout'))]),
                'maxRetries' => config('ai.max_retries'),
            ],
        );
    }

    /** Chuyển lỗi SDK sang thông điệp an toàn, không lộ secret. */
    private function normalize(Throwable $e): ProviderException
    {
        return match (true) {
            $e instanceof ProviderException => $e,
            $e instanceof AuthenticationException => new ProviderException('API key không hợp lệ hoặc đã bị thu hồi.', 'AUTHENTICATION_FAILED'),
            $e instanceof PermissionDeniedException => new ProviderException('API key không có quyền dùng model/tính năng này.', 'PERMISSION_DENIED'),
            $e instanceof NotFoundException => new ProviderException('Model hoặc endpoint không tồn tại.', 'NOT_FOUND'),
            $e instanceof RateLimitException => new ProviderException('Provider đang giới hạn tốc độ. Vui lòng thử lại sau.', 'RATE_LIMITED', true),
            $e instanceof BadRequestException => new ProviderException('Yêu cầu gửi tới Provider không hợp lệ.', 'BAD_REQUEST'),
            $e instanceof APIStatusException => new ProviderException('Provider trả lỗi (HTTP '.$e->status.').', 'PROVIDER_ERROR', $e->status >= 500),
            $e instanceof APIConnectionException => new ProviderException('Không kết nối được tới Provider hoặc quá thời gian chờ.', 'CONNECTION_ERROR', true),
            default => new ProviderException('Lỗi không xác định khi gọi Provider.', 'UNKNOWN_ERROR'),
        };
    }
}
