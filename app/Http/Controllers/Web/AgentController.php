<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\AgentRequest;
use App\Models\Agent;
use App\Models\AiProvider;
use App\Services\AgentService;
use Illuminate\Support\Facades\Gate;

class AgentController extends Controller
{
    public function __construct(private AgentService $agents) {}

    public function index()
    {
        Gate::authorize('agents.view');

        return view('agents.index', ['agents' => Agent::with('provider')->orderBy('name')->get()]);
    }

    public function create()
    {
        Gate::authorize('agents.manage');

        return view('agents.form', ['agent' => new Agent(['enabled' => true]), 'providers' => AiProvider::orderBy('name')->get()]);
    }

    public function store(AgentRequest $request)
    {
        $this->agents->create($request->user(), $request->validated());

        return redirect()->route('agents.index')->with('success', 'Đã thêm Agent.');
    }

    public function edit(Agent $agent)
    {
        Gate::authorize('agents.view');

        return view('agents.form', [
            'agent' => $agent->load('versions.creator:id,name'),
            'providers' => AiProvider::orderBy('name')->get(),
        ]);
    }

    public function update(AgentRequest $request, Agent $agent)
    {
        $this->agents->update($agent, $request->user(), $request->validated());

        return redirect()->route('agents.edit', $agent)->with('success', 'Đã lưu Agent (phiên bản '.$agent->version.').');
    }
}
