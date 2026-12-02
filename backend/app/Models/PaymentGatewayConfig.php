<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGatewayConfig extends Model
{
    protected $fillable = ['provider', 'publishable_key', 'secret_key', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'publishable_key' => 'encrypted',
            'secret_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
        ];
    }
}
