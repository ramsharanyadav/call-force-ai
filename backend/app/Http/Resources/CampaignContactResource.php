<?php

namespace App\Http\Resources;

use App\Models\CampaignContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CampaignContact */
class CampaignContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'context' => $this->context,
            'custom_fields' => $this->custom_fields ?? [],
            'phone_e164' => $this->phone_e164,
            'status' => $this->status,
            'attempts' => $this->attempts,
            'duration_seconds' => $this->duration_seconds,
            'cost_paise' => $this->cost_paise,
            'revenue_paise' => $this->revenue_paise,
            'last_attempt_at' => $this->last_attempt_at,
            'last_error' => $this->last_error,
        ];
    }
}
