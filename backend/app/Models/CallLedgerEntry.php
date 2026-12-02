<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallLedgerEntry extends Model
{
    // The live ledger table may not have an updated_at column. Ledger entries
    // are finalized in place by the fake dialer, so keep created_at and avoid
    // making every insert/update depend on updated_at being present.
    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id', 'agent_id', 'call_reference', 'direction', 'status', 'started_at',
        'duration_seconds', 'cost_paise', 'revenue_paise', 'currency',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'duration_seconds' => 'integer',
            'cost_paise' => 'integer',
            'revenue_paise' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
