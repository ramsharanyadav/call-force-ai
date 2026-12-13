<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AgentFilterRequest;
use App\Http\Requests\StoreAgentRequest;
use App\Http\Requests\UpdateAgentRequest;
use App\Http\Resources\AgentResource;
use App\Models\Agent;
use App\Services\AgentQuery;
use Illuminate\Http\JsonResponse;

class AgentController extends Controller
{
    public function __construct(private readonly AgentQuery $agents) {}

    public function index(AgentFilterRequest $request)
    {
        $filters = $request->validated();
        $results = $this->agents->apply($filters)->with('organization:id,name')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        return AgentResource::collection($results);
    }

    public function store(StoreAgentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] = $data['status'] ?? 'active';
        $data['languages'] = $data['languages'] ?? [];
        $data['call_transfer_enabled'] = $data['call_transfer_enabled'] ?? false;
        $data['call_transfer_target'] = $data['call_transfer_enabled'] ? $data['call_transfer_target'] : null;
        $agent = Agent::create($data)->load('organization:id,name');

        return (new AgentResource($agent))->response()->setStatusCode(201);
    }

    public function show(Agent $agent): AgentResource
    {
        return new AgentResource($agent->load('organization:id,name'));
    }

    public function update(UpdateAgentRequest $request, Agent $agent): AgentResource
    {
        $data = $request->validated();
        if (array_key_exists('call_transfer_enabled', $data) && ! $data['call_transfer_enabled']) {
            $data['call_transfer_target'] = null;
        }
        $agent->update($data);

        return new AgentResource($agent->load('organization:id,name'));
    }

    public function destroy(Agent $agent): JsonResponse
    {
        $agent->delete();

        return response()->json(status: 204);
    }
}
