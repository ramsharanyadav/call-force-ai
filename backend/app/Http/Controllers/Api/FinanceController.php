<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FinanceFilterRequest;
use App\Http\Resources\CallLedgerResource;
use App\Services\FinanceQuery;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function __construct(private readonly FinanceQuery $finance) {}

    public function calls(FinanceFilterRequest $request)
    {
        $filters = $request->validated();
        $rows = $this->finance->apply($filters)
            ->with(['organization:id,name', 'agent:id,name'])
            ->orderByDesc('started_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        return CallLedgerResource::collection($rows);
    }

    public function summary(FinanceFilterRequest $request): JsonResponse
    {
        $query = $this->finance->apply($request->validated());
        $totals = (clone $query)->selectRaw(
            'COUNT(*) as calls_count, COALESCE(SUM(cost_paise), 0) as cost_paise, COALESCE(SUM(revenue_paise), 0) as revenue_paise'
        )->first();
        $cost = (int) $totals->cost_paise;
        $revenue = (int) $totals->revenue_paise;
        $profit = $revenue - $cost;

        $organizations = (clone $query)
            ->join('organizations', 'organizations.id', '=', 'call_ledger_entries.organization_id')
            ->selectRaw('organizations.id as organization_id, organizations.name as organization_name, COUNT(*) as calls_count, SUM(call_ledger_entries.cost_paise) as cost_paise, SUM(call_ledger_entries.revenue_paise) as revenue_paise')
            ->groupBy('organizations.id', 'organizations.name')
            ->orderBy('organizations.name')
            ->get()
            ->map(function ($row): array {
                $cost = (int) $row->cost_paise;
                $revenue = (int) $row->revenue_paise;
                $profit = $revenue - $cost;

                return [
                    'organization_id' => (int) $row->organization_id,
                    'organization_name' => $row->organization_name,
                    'calls_count' => (int) $row->calls_count,
                    'cost_paise' => $cost,
                    'revenue_paise' => $revenue,
                    'profit_paise' => $profit,
                    'margin_bps' => $revenue === 0 ? null : intdiv($profit * 10000, $revenue),
                ];
            });

        return response()->json(['data' => [
            'calls_count' => (int) $totals->calls_count,
            'cost_paise' => $cost,
            'revenue_paise' => $revenue,
            'profit_paise' => $profit,
            'margin_bps' => $revenue === 0 ? null : intdiv($profit * 10000, $revenue),
            'organizations' => $organizations,
        ]]);
    }

    public function export(FinanceFilterRequest $request): StreamedResponse
    {
        $query = $this->finance->apply($request->validated())
            ->with(['organization:id,name', 'agent:id,name'])
            ->orderBy('started_at')->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Call reference', 'Organization', 'Agent', 'Direction', 'Status', 'Started at', 'Duration seconds', 'Cost (paise)', 'Revenue (paise)', 'Profit (paise)']);
            $query->chunkById(500, function ($rows) use ($output): void {
                foreach ($rows as $row) {
                    fputcsv($output, [
                        $this->safeCsv($row->call_reference),
                        $this->safeCsv($row->organization?->name),
                        $this->safeCsv($row->agent?->name),
                        $row->direction,
                        $row->status,
                        $row->started_at->toIso8601String(),
                        $row->duration_seconds,
                        $row->cost_paise,
                        $row->revenue_paise,
                        $row->revenue_paise - $row->cost_paise,
                    ]);
                }
            });
            fclose($output);
        }, 'finance-call-ledger.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsv(?string $value): string
    {
        return $value !== null && preg_match('/^[=+\-@]/', $value) ? "'".$value : ($value ?? '');
    }
}
