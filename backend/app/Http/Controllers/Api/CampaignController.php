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
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function exportReport(Campaign $campaign): StreamedResponse
    {
        $customColumns = [];
        foreach ($campaign->contacts()->select('custom_fields')->cursor() as $contact) {
            foreach (array_keys($contact->custom_fields ?? []) as $column) {
                $customColumns[$column] = true;
            }
        }
        $customColumns = array_keys($customColumns);

        return response()->streamDownload(function () use ($campaign, $customColumns): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, array_map($this->safeCsv(...), array_merge([
                'campaign_id', 'campaign_name', 'outbound_number', 'name', 'phone_e164', 'context', 'status',
                'attempts', 'duration_seconds', 'cost_paise', 'revenue_paise', 'last_attempt_at', 'last_error',
            ], $customColumns)));

            $campaign->contacts()->orderBy('id')->chunkById(500, function ($contacts) use ($output, $campaign, $customColumns): void {
                foreach ($contacts as $contact) {
                    $row = [
                        $campaign->id, $campaign->name, $campaign->outbound_number, $contact->name,
                        $contact->phone_e164, $contact->context, $contact->status, $contact->attempts,
                        $contact->duration_seconds, $contact->cost_paise, $contact->revenue_paise,
                        $contact->last_attempt_at?->toISOString(), $contact->last_error,
                    ];
                    foreach ($customColumns as $column) {
                        $row[] = $contact->custom_fields[$column] ?? null;
                    }
                    fputcsv($output, array_map($this->safeCsv(...), $row));
                }
            });

            fclose($output);
        }, 'campaign-'.$campaign->id.'-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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

    private function safeCsv(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        return preg_match('/^[\s=+\-@]/u', $value) ? "'".$value : $value;
    }
}
