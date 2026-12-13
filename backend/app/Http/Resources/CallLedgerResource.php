<?php

namespace App\Http\Resources;

use App\Models\CallLedgerEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CallLedgerEntry */
class CallLedgerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profit = $this->revenue_paise - $this->cost_paise;

        return [
            'id' => $this->id,
            'call_reference' => $this->call_reference,
            'organization' => $this->whenLoaded('organization', fn () => ['id' => $this->organization->id, 'name' => $this->organization->name]),
            'agent' => $this->whenLoaded('agent', fn () => $this->agent ? ['id' => $this->agent->id, 'name' => $this->agent->name] : null),
            'direction' => $this->direction,
            'status' => $this->status,
            'started_at' => $this->started_at,
            'duration_seconds' => $this->duration_seconds,
            'cost_paise' => $this->cost_paise,
            'revenue_paise' => $this->revenue_paise,
            'profit_paise' => $profit,
            'currency' => $this->currency,
        ];
    }
}
