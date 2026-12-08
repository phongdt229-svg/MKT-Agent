<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProviderRequest;
use App\Models\AiProvider;
use App\Services\Ai\ProviderManager;
use App\Services\ProviderService;
use Illuminate\Support\Facades\Gate;

class ProviderController extends Controller
{
    public function __construct(private ProviderService $providers) {}

    public function index()
    {
        Gate::authorize('providers.view');

        return ApiResponse::ok(AiProvider::orderBy('name')->get()->map(fn ($p) => $this->payload($p)));
    }

    public function store(ProviderRequest $request)
    {
        return ApiResponse::ok($this->payload($this->providers->create($request->user(), $request->validated())), 201);
    }

    public function update(ProviderRequest $request, AiProvider $provider)
    {
        $result = $this->providers->update($provider, $request->user(), $request->validated());

        return ApiResponse::ok($this->payload($result['provider']), 200, ['warnings' => $result['warnings']]);
    }

    public function test(AiProvider $provider, ProviderManager $manager)
    {
        Gate::authorize('providers.manage');

        return ApiResponse::ok($manager->test($provider) + ['provider' => $this->payload($provider->fresh())]);
    }

    /** API key không bao giờ được trả về: chỉ trạng thái và 4 ký tự cuối. */
    private function payload(AiProvider $p): array
    {
        return $p->toArray() + ['has_api_key' => $p->hasApiKey(), 'api_key_masked' => $p->maskedKey()];
    }
}
