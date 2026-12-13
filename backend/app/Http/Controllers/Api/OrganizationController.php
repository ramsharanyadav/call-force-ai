<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BulkOrganizationRequest;
use App\Http\Requests\OrganizationFilterRequest;
use App\Http\Requests\OrganizationStatusRequest;
use App\Http\Requests\StoreOrganizationRequest;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Services\OrganizationQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationQuery $organizations) {}

    public function index(OrganizationFilterRequest $request)
    {
        $filters = $request->validated();
        $query = $this->organizations->apply($filters)->withCount('agents')->orderByDesc('created_at')->orderByDesc('id');
        $query->with('wallet');

        return OrganizationResource::collection($query->paginate((int) ($filters['per_page'] ?? 20))->withQueryString());
    }

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        $organization = DB::transaction(function () use ($request): Organization {
            $organization = Organization::create($request->validated());

            return $organization;
        });

        return (new OrganizationResource($organization->load('wallet')->loadCount('agents')))->response()->setStatusCode(201);
    }

    public function show(Organization $organization): OrganizationResource
    {
        $organization->load(['agents:id,organization_id,name,status'])->loadCount('agents');
        $organization->load('wallet');

        return new OrganizationResource($organization);
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization): OrganizationResource
    {
        $organization->update($request->validated());

        return new OrganizationResource($organization->load('wallet')->loadCount('agents'));
    }

    public function updateStatus(OrganizationStatusRequest $request, Organization $organization): OrganizationResource
    {
        $organization->update($request->validated());

        return new OrganizationResource($organization->load('wallet')->loadCount('agents'));
    }

    public function destroy(Organization $organization): JsonResponse
    {
        $organization->delete();

        return response()->json(status: 204);
    }

    public function bulk(BulkOrganizationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $query = Organization::query()->whereIn('id', $data['ids']);
        $count = match ($data['action']) {
            'activate' => $query->update(['status' => 'active']),'deactivate' => $query->update(['status' => 'inactive']),'delete' => $query->delete()
        };

        return response()->json(['action' => $data['action'], 'affected' => $count]);
    }

    public function export(OrganizationFilterRequest $request): StreamedResponse
    {
        $query = $this->organizations->apply($request->validated())->with('wallet');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'name', 'contact_email', 'contact_phone', 'status', 'sms_enabled', 'call_transfer_enabled', 'caller_memory_enabled', 'wallet_balance_paise', 'created_at']);
            $query->chunkById(500, function ($rows) use ($out): void {
                foreach ($rows as $org) {
                    fputcsv($out, [$org->id, $this->safeCsv($org->name), $this->safeCsv($org->contact_email),
                        $this->safeCsv($org->contact_phone), $org->status, (int) $org->sms_enabled, (int) $org->call_transfer_enabled,
                        (int) $org->caller_memory_enabled, $org->wallet?->balance_paise ?? 0, $org->created_at?->toISOString()]);
                }
            });
            fclose($out);
        }, 'organizations.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsv(?string $value): ?string
    {
        return $value !== null && preg_match('/^[\s=+\-@]/u', $value) ? "'{$value}" : $value;
    }
}
