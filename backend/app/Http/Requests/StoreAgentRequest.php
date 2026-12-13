<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['organization_id' => ['required', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'min:2', 'max:255'], 'phone_number' => ['nullable', 'string', 'regex:/^\\+[1-9][0-9]{1,14}$/'], 'status' => ['sometimes', 'in:active,inactive'],
            'direction' => ['required', 'in:inbound,outbound'], 'channel' => ['required', 'in:sip,web'],
            'voice' => ['nullable', 'string', 'max:100'], 'languages' => ['sometimes', 'array', 'max:20'],
            'languages.*' => ['required', 'string', 'max:50'], 'call_transfer_enabled' => ['sometimes', 'boolean'],
            'call_transfer_target' => ['nullable', 'string', 'max:64', Rule::requiredIf($this->boolean('call_transfer_enabled'))]];
    }
}
