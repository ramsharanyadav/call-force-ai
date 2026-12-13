<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'], 'contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'], 'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sms_enabled' => ['sometimes', 'boolean'], 'call_transfer_enabled' => ['sometimes', 'boolean'], 'caller_memory_enabled' => ['sometimes', 'boolean']];
    }
}
