<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\AgentRequest;
use App\Models\Agent;
use App\Services\AgentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AgentController extends Controller
{
    public function __construct(private AgentService $agents) {}

    public function index(Request $request)
    {
        Gate::authorize('agents.view');
        $query = Agent::with('provider:id,name,type,enabled')->orderBy('name');
        if ($request->has('enabled')) {
            $query->where('enabled', $request->boolean('enabled'));
        }

        return ApiResponse::ok($query->get());
    }

    public function store(AgentRequest $request)
    {
        return ApiResponse::ok($this->agents->create($request->user(), $request->validated()), 201);
    }

    public function show(Agent $agent)
    {
        Gate::authorize('agents.view');

        return ApiResponse::ok($agent->load('provider:id,name,type,enabled', 'versions'));
    }

    public function update(AgentRequest $request, Agent $agent)
    {
        return ApiResponse::ok($this->agents->update($agent, $request->user(), $request->validated()));
    }
}
