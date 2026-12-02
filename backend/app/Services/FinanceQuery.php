<?php

namespace App\Services;

use App\Models\CallLedgerEntry;
use Illuminate\Database\Eloquent\Builder;

class FinanceQuery
{
    /** @param array<string, mixed> $filters */
    public function apply(array $filters): Builder
    {
        return CallLedgerEntry::query()
            ->when($filters['organization_id'] ?? null, fn (Builder $q, int $id) => $q->where('call_ledger_entries.organization_id', $id))
            ->when($filters['agent_id'] ?? null, fn (Builder $q, int $id) => $q->where('call_ledger_entries.agent_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('call_ledger_entries.status', $status))
            ->when($filters['direction'] ?? null, fn (Builder $q, string $direction) => $q->where('call_ledger_entries.direction', $direction))
            ->when($filters['started_from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('call_ledger_entries.started_at', '>=', $date))
            ->when($filters['started_to'] ?? null, fn (Builder $q, string $date) => $q->whereDate('call_ledger_entries.started_at', '<=', $date))
            ->when($filters['profit_filter'] ?? null, function (Builder $q, string $filter): void {
                $operator = match ($filter) {
                    'profit' => '>',
                    'loss' => '<',
                    default => '=',
                };
                $q->whereColumn('call_ledger_entries.revenue_paise', $operator, 'call_ledger_entries.cost_paise');
            });
    }
}
