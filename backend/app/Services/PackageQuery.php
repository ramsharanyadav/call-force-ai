<?php

namespace App\Services;

use App\Models\Package;
use Illuminate\Database\Eloquent\Builder;

class PackageQuery
{
    /** @param array<string,mixed> $filters */
    public function apply(array $filters): Builder
    {
        return Package::query()
            ->when($filters['search'] ?? null, fn (Builder $q, string $term) => $q->where('name', 'like', "%{$term}%"))
            ->when(isset($filters['is_active']), fn (Builder $q) => $q->where('is_active', $filters['is_active']));
    }
}
