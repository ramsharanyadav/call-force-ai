<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackagePurchase extends Model
{
    protected $fillable = ['organization_id', 'organization_name', 'package_id', 'package_name', 'amount_paise', 'credit_paise', 'currency', 'status', 'gateway', 'gateway_reference', 'checkout_url', 'idempotency_key', 'paid_at'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer', 'credit_paise' => 'integer', 'paid_at' => 'datetime'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
