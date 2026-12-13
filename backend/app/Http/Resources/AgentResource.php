<?php

namespace App\Http\Resources;

use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Agent */
class AgentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'organization_id' => $this->organization_id, 'organization' => $this->whenLoaded('organization', fn () => ['id' => $this->organization->id, 'name' => $this->organization->name]),
            'name' => $this->name, 'phone_number' => $this->phone_number, 'status' => $this->status, 'direction' => $this->direction, 'channel' => $this->channel,
            'voice' => $this->voice, 'languages' => $this->languages ?? [],
            'call_transfer_enabled' => $this->call_transfer_enabled, 'call_transfer_target' => $this->call_transfer_target,
            'created_at' => $this->created_at];
    }
}
