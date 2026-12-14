<?php

namespace App\Http\Controllers\Web;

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

        return view('providers.index', ['providers' => AiProvider::withCount('agents')->orderBy('name')->get()]);
    }

    public function create()
    {
        Gate::authorize('providers.manage');

        return view('providers.form', ['provider' => new AiProvider(['type' => 'gemini', 'default_model' => 'gemini-3.5-flash-lite', 'enabled' => true, 'timeout_seconds' => 180])]);
    }

    public function store(ProviderRequest $request)
    {
        $this->providers->create($request->user(), $request->validated());

        return redirect()->route('providers.index')->with('success', 'Đã thêm Provider.');
    }

    public function edit(AiProvider $provider)
    {
        Gate::authorize('providers.manage');

        return view('providers.form', ['provider' => $provider]);
    }

    public function update(ProviderRequest $request, AiProvider $provider)
    {
        $result = $this->providers->update($provider, $request->user(), $request->validated());
        $redirect = redirect()->route('providers.index')->with('success', 'Đã lưu Provider.');

        return $result['warnings'] ? $redirect->with('error', implode(' ', $result['warnings'])) : $redirect;
    }

    public function test(AiProvider $provider, ProviderManager $manager)
    {
        Gate::authorize('providers.manage');
        $result = $manager->test($provider);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
