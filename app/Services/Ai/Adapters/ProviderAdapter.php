<?php

namespace App\Services\Ai\Adapters;

use App\Models\AiProvider;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\GenerateResponse;
use App\Services\Ai\ProviderException;

/**
 * Giao diện thống nhất cho mọi nhà cung cấp AI (AI_PROVIDER_AGENT.md §2).
 */
interface ProviderAdapter
{
    /** @throws ProviderException */
    public function generate(AiProvider $provider, GenerateRequest $request): GenerateResponse;

    /**
     * Kiểm tra kết nối. Trả về thông điệp ngắn khi thành công.
     *
     * @throws ProviderException
     */
    public function healthCheck(AiProvider $provider): string;
}
