<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FinanceFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'status' => ['nullable', 'in:answered,declined,unanswered,failed'],
            'direction' => ['nullable', 'in:inbound,outbound'],
            'started_from' => ['nullable', 'date'],
            'started_to' => ['nullable', 'date', 'after_or_equal:started_from'],
            'profit_filter' => ['nullable', 'in:profit,loss,break_even'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
