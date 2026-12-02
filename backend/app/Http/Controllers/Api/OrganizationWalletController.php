<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\WalletTransactionFilterRequest;
use App\Http\Resources\WalletResource;
use App\Http\Resources\WalletTransactionResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class OrganizationWalletController extends Controller
{
    public function show(Organization $organization): WalletResource
    {
        Gate::authorize('viewWalletBalance', $organization);

        $wallet = $organization->wallet()->firstOrCreate([], ['balance_paise' => 0, 'currency' => 'INR']);

        return new WalletResource($wallet);
    }

    public function transactions(WalletTransactionFilterRequest $request, Organization $organization)
    {
        Gate::authorize('viewWalletLedger', $organization);

        $filters = $request->validated();
        $wallet = $organization->wallet()->firstOrCreate([], ['balance_paise' => 0, 'currency' => 'INR']);
        $transactions = $wallet->transactions()
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->when($filters['created_from'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        return WalletTransactionResource::collection($transactions);
    }
}
