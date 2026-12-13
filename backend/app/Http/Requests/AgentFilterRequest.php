<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AgentFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:255'], 'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'status' => ['nullable', 'in:active,inactive'], 'direction' => ['nullable', 'in:inbound,outbound'],
            'channel' => ['nullable', 'in:sip,web'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']];
    }
}
