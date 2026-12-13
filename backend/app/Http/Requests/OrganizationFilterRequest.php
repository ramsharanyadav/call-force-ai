<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OrganizationFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:255'], 'status' => ['nullable', 'in:active,inactive'],
            'created_from' => ['nullable', 'date'], 'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            'sms_enabled' => ['nullable', 'boolean'], 'call_transfer_enabled' => ['nullable', 'boolean'], 'caller_memory_enabled' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100']];
    }
}
