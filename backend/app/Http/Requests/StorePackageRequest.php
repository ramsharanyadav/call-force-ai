<?php

namespace App\Http\Requests;

use App\Payments\Contracts\PaymentProvider;
use Illuminate\Foundation\Http\FormRequest;

class StorePackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:2', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'price_paise' => ['required', 'integer', 'min:'.app(PaymentProvider::class)->minimumChargePaise()], 'credit_paise' => ['required', 'integer', 'min:1'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'], 'is_active' => ['sometimes', 'boolean']];
    }
}
