<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseHistoryFilterRequest;
use App\Http\Resources\PackagePurchaseResource;
use App\Models\PackagePurchase;

class PackagePurchaseController extends Controller
{
    public function index(PurchaseHistoryFilterRequest $request)
    {
        $filters = $request->validated();
        $rows = PackagePurchase::query()->with(['organization:id,name', 'package:id,name'])
            ->when($filters['purchase_id'] ?? null, fn ($q, int $id) => $q->whereKey($id))
            ->when($filters['organization_id'] ?? null, fn ($q, int $id) => $q->where('organization_id', $id))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when($filters['created_from'] ?? null, fn ($q, string $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn ($q, string $date) => $q->whereDate('created_at', '<=', $date))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        return PackagePurchaseResource::collection($rows);
    }
}
