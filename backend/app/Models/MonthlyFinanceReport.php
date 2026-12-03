<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyFinanceReport extends Model
{
    protected $fillable = [
        'period_start', 'period_end', 'status', 'recipient_count',
        'dispatched_at', 'sent_at', 'failure_message',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'recipient_count' => 'integer',
            'dispatched_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
