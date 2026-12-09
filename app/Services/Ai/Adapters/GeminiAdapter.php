<?php

namespace App\Services\Ai\Adapters;

use App\Models\AiProvider;

/**
 * Google Gemini qua cổng tương thích OpenAI của Gemini API
 * (https://generativelanguage.googleapis.com/v1beta/openai/chat/completions, xác thực Bearer API key).
 *
 * - Không cần nhập Base URL.
 * - Nếu Provider chưa lưu API key riêng thì dùng GEMINI_API_KEY trong .env (chung key với làm phim Gemini).
 * - Token "suy nghĩ" (thinking) được Google tính phí như token đầu ra; adapter cha đã cộng phần này.
 */
class GeminiAdapter extends OpenAiCompatibleAdapter
{
    protected function baseUrl(AiProvider $provider): ?string
    {
        return $provider->base_url ?: config('ai.gemini.base_url');
    }

    protected function apiKey(AiProvider $provider): ?string
    {
        return $provider->api_key ?: config('ai.gemini.api_key');
    }
}
