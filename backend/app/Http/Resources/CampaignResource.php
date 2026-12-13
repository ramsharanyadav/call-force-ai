<?php

namespace App\Http\Resources;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Campaign */
class CampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => $this->organization ? ['id' => $this->organization->id, 'name' => $this->organization->name] : null),
            'agent_id' => $this->agent_id,
            'agent' => $this->whenLoaded('agent', fn () => $this->agent ? ['id' => $this->agent->id, 'name' => $this->agent->name] : null),
            'name' => $this->name,
            'outbound_number' => $this->outbound_number,
            'status' => $this->status,
            'contacts_count' => $this->contacts_count ?? null,
            'pending_count' => $this->pending_count ?? null,
            'dialing_count' => $this->dialing_count ?? null,
            'in_progress_count' => $this->in_progress_count ?? null,
            'ended_count' => $this->ended_count ?? null,
            'declined_count' => $this->declined_count ?? null,
            'unanswered_count' => $this->unanswered_count ?? null,
            'failed_count' => $this->failed_count ?? null,
            'cancelled_count' => $this->cancelled_count ?? null,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
        ];
    }
}
