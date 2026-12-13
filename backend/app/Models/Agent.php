<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agent extends Model
{
    use SoftDeletes;

    protected $fillable = ['organization_id', 'name', 'phone_number', 'status', 'direction', 'channel', 'voice', 'languages', 'call_transfer_enabled', 'call_transfer_target'];

    protected function casts(): array
    {
        return ['languages' => 'array', 'call_transfer_enabled' => 'boolean'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
