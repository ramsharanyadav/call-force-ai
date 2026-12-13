<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class WalletTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['wallet_id', 'type', 'amount_paise', 'balance_after_paise', 'reference_type', 'reference_id', 'idempotency_key', 'description'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer', 'balance_after_paise' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Wallet transactions are append-only.'));
        static::deleting(fn () => throw new LogicException('Wallet transactions are append-only.'));
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
