<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CampaignFilterRequest;
use App\Http\Requests\UploadCampaignRequest;
use App\Http\Resources\CampaignContactResource;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Services\Campaigns\CampaignService;
use Illuminate\Http\JsonResponse;

class CampaignController extends Controller
{
    public function index(CampaignFilterRequest $request)
    {
        $filters = $request->validated();
        $campaigns = Campaign::query()->with(['organization:id,name', 'agent:id,name'])
            ->when($filters['organization_id'] ?? null, fn ($q, int $id) => $q->where('organization_id', $id))
            ->when($filters['agent_id'] ?? null, fn ($q, int $id) => $q->where('agent_id', $id))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when($filters['created_from'] ?? null, fn ($q, string $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn ($q, string $date) => $q->whereDate('created_at', '<=', $date))
            ->withCount($this->statusCounts())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        return CampaignResource::collection($campaigns);
    }

    public function store(UploadCampaignRequest $request, CampaignService $campaigns): JsonResponse
    {
        $result = $campaigns->createFromUpload($request->validated());

        return response()->json([
            'data' => new CampaignResource($result['campaign']),
            'import' => $result['import'],
        ], 201);
    }

    public function show(Campaign $campaign): CampaignResource
    {
        return new CampaignResource($campaign->load(['organization:id,name', 'agent:id,name'])->loadCount($this->statusCounts()));
    }

    public function contacts(Campaign $campaign)
    {
        return CampaignContactResource::collection($campaign->contacts()->orderBy('id')->paginate(100));
    }

    public function progress(Campaign $campaign): JsonResponse
    {
        $counts = $campaign->contacts()->selectRaw('status, COUNT(*) as total, SUM(duration_seconds) as duration_seconds, SUM(cost_paise) as cost_paise, SUM(revenue_paise) as revenue_paise')
            ->groupBy('status')->get()->keyBy('status');
        $statuses = ['pending', 'dialing', 'in_progress', 'ended', 'declined', 'unanswered', 'failed', 'cancelled'];
        $progress = [];
        foreach ($statuses as $status) {
            $row = $counts->get($status);
            $progress[$status] = (int) ($row->total ?? 0);
        }
        $total = array_sum($progress);
        $finished = $total - $progress['pending'] - $progress['dialing'] - $progress['in_progress'];

        return response()->json(['data' => [
            'campaign_id' => $campaign->id,
            'status' => $campaign->status,
            'total' => $total,
            'finished' => $finished,
            'progress_percent' => $total === 0 ? 0 : intdiv($finished * 100, $total),
            'contacts' => $progress,
            'duration_seconds' => (int) $counts->sum('duration_seconds'),
            'cost_paise' => (int) $counts->sum('cost_paise'),
            'revenue_paise' => (int) $counts->sum('revenue_paise'),
        ]]);
    }

    public function report(Campaign $campaign): JsonResponse
    {
        return $this->progress($campaign);
    }

    public function start(Campaign $campaign, CampaignService $service): CampaignResource
    {
        return new CampaignResource($service->start($campaign)->loadCount($this->statusCounts()));
    }

    public function pause(Campaign $campaign, CampaignService $service): CampaignResource
    {
        return new CampaignResource($service->pause($campaign)->loadCount($this->statusCounts()));
    }

    public function resume(Campaign $campaign, CampaignService $service): CampaignResource
    {
        return new CampaignResource($service->start($campaign)->loadCount($this->statusCounts()));
    }

    public function stop(Campaign $campaign, CampaignService $service): CampaignResource
    {
        return new CampaignResource($service->stop($campaign)->loadCount($this->statusCounts()));
    }

    private function statusCounts(): array
    {
        $statuses = ['pending', 'dialing', 'in_progress', 'ended', 'declined', 'unanswered', 'failed', 'cancelled'];
        $counts = ['contacts as contacts_count'];
        foreach ($statuses as $status) {
            $counts['contacts as '.$status.'_count'] = fn ($query) => $query->where('status', $status);
        }

        return $counts;
    }
}
