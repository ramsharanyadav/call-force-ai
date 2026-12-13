<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor' => $this->whenLoaded('user', fn () => $this->user ? [
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'action' => $this->action,
            'method' => $this->method,
            'route' => $this->route,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'status_code' => $this->status_code,
            'ip_address' => $this->ip_address,
            'changed_fields' => $this->changed_fields ?? [],
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
