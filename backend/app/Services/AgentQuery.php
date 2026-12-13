<?php

namespace App\Services;

use App\Models\Agent;
use Illuminate\Database\Eloquent\Builder;

class AgentQuery
{
    /** @param array<string,mixed> $filters */
    public function apply(array $filters): Builder
    {
        return Agent::query()
            ->when($filters['search'] ?? null, function (Builder $q, string $term): void {
                $q->where('name', 'like', "%{$term}%");
            })
            ->when($filters['organization_id'] ?? null, fn (Builder $q, int $id) => $q->where('organization_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['direction'] ?? null, fn (Builder $q, string $direction) => $q->where('direction', $direction))
            ->when($filters['channel'] ?? null, fn (Builder $q, string $channel) => $q->where('channel', $channel));
    }
}
