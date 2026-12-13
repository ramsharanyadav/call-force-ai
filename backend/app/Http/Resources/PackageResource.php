<?php

namespace App\Http\Resources;

use App\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Package */
class PackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'description' => $this->description, 'price_paise' => $this->price_paise,
            'credit_paise' => $this->credit_paise, 'validity_days' => $this->validity_days, 'is_active' => $this->is_active,
            'created_at' => $this->created_at];
    }
}
