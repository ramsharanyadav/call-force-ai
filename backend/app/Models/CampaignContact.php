<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignContact extends Model
{
    protected $fillable = ['campaign_id', 'name', 'phone_e164', 'status', 'attempts', 'duration_seconds', 'cost_paise', 'revenue_paise', 'last_attempt_at', 'last_error'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'duration_seconds' => 'integer', 'cost_paise' => 'integer', 'revenue_paise' => 'integer', 'last_attempt_at' => 'datetime'];
    }

    public function campaign(): BelongsTo { return $this->belongsTo(Campaign::class); }
}
