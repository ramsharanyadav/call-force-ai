<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentGatewayConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'publishable_key' => ['sometimes', 'string', 'min:1', 'max:512'],
            'secret_key' => ['sometimes', 'string', 'min:1', 'max:512'],
            'webhook_secret' => ['sometimes', 'string', 'min:1', 'max:512'],
        ];
    }
}
