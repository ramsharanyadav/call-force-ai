<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Package extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'description', 'price_paise', 'credit_paise', 'validity_days', 'is_active'];

    protected function casts(): array
    {
        return ['price_paise' => 'integer', 'credit_paise' => 'integer', 'validity_days' => 'integer', 'is_active' => 'boolean'];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(PackagePurchase::class);
    }
}
