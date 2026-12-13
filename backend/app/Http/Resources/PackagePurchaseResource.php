<?php

namespace App\Http\Resources;

use App\Models\PackagePurchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PackagePurchase */
class PackagePurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'organization_id' => $this->organization_id,
            'organization_name' => $this->organization?->name ?? $this->organization_name,
            'package_id' => $this->package_id, 'package_name' => $this->package_name,
            'current_package_name' => $this->whenLoaded('package', fn () => $this->package?->name),
            'amount_paise' => $this->amount_paise, 'credit_paise' => $this->credit_paise, 'currency' => $this->currency,
            'status' => $this->status, 'gateway' => $this->gateway, 'gateway_reference' => $this->gateway_reference,
            'paid_at' => $this->paid_at, 'created_at' => $this->created_at];
    }
}
