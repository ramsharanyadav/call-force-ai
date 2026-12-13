<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory,SoftDeletes;

    protected static function booted(): void
    {
        static::created(function (Organization $organization): void {
            $organization->wallet()->firstOrCreate([], ['balance_paise' => 0, 'currency' => 'INR']);
        });
    }

    protected $fillable = ['name', 'contact_email', 'contact_phone', 'status', 'sms_enabled', 'call_transfer_enabled', 'caller_memory_enabled'];

    protected function casts(): array
    {
        return ['sms_enabled' => 'boolean', 'call_transfer_enabled' => 'boolean', 'caller_memory_enabled' => 'boolean'];
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }

    public function calls(): HasMany
    {
        return $this->hasMany(CallLedgerEntry::class);
    }
}
