<?php

namespace App\Http\Resources;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organization */
class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'contact_email' => $this->contact_email, 'contact_phone' => $this->contact_phone,
            'status' => $this->status, 'sms_enabled' => $this->sms_enabled, 'call_transfer_enabled' => $this->call_transfer_enabled,
            'caller_memory_enabled' => $this->caller_memory_enabled, 'agents_count' => $this->whenCounted('agents'),
            'wallet' => $this->when($request->user()?->can('organizations.view') && $this->resource->relationLoaded('wallet'), function (): ?array {
                if (! $this->wallet) {
                    return null;
                }
                $wallet = ['balance_paise' => $this->wallet->balance_paise, 'currency' => $this->wallet->currency];
                if ($this->wallet->relationLoaded('transactions') && $request->user()?->can('finance.view')) {
                    $wallet['transactions'] = $this->wallet->transactions->map(fn ($t) => [
                        'id' => $t->id, 'type' => $t->type, 'amount_paise' => $t->amount_paise, 'balance_after_paise' => $t->balance_after_paise,
                        'reference_type' => $t->reference_type, 'reference_id' => $t->reference_id, 'description' => $t->description, 'created_at' => $t->created_at,
                    ]);
                }

                return $wallet;
            }),
            'agents' => $this->whenLoaded('agents', fn () => $this->agents->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'status' => $a->status])),
            'created_at' => $this->created_at];
    }
}
