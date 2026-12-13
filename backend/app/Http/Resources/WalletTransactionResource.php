<?php

namespace App\Http\Resources;

use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WalletTransaction */
class WalletTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount_paise' => (int) $this->amount_paise,
            'balance_after_paise' => (int) $this->balance_after_paise,
            'reference_type' => $this->reference_type,
            'reference_id' => (int) $this->reference_id,
            'description' => $this->description,
            'created_at' => $this->created_at,
        ];
    }
}
