<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;

class OrganizationQuery
{
    /** @param array<string,mixed> $filters */
    public function apply(array $filters): Builder
    {
        return Organization::query()
            ->when($filters['search'] ?? null, function (Builder $q, string $term): void {
                $q->where(function (Builder $nested) use ($term): void {
                    $nested->where('name', 'like', "%{$term}%")->orWhere('contact_email', 'like', "%{$term}%")->orWhere('contact_phone', 'like', "%{$term}%");
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['created_from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '<=', $date))
            ->when(isset($filters['sms_enabled']), fn (Builder $q) => $q->where('sms_enabled', $filters['sms_enabled']))
            ->when(isset($filters['call_transfer_enabled']), fn (Builder $q) => $q->where('call_transfer_enabled', $filters['call_transfer_enabled']))
            ->when(isset($filters['caller_memory_enabled']), fn (Builder $q) => $q->where('caller_memory_enabled', $filters['caller_memory_enabled']));
    }
}
