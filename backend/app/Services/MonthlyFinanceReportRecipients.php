<?php

namespace App\Services;

use App\Models\User;

class MonthlyFinanceReportRecipients
{
    /** @return list<string> */
    public function all(): array
    {
        $configured = config('finance_reports.recipients', []);
        if ($configured !== []) {
            return $configured;
        }

        return User::query()->role('Finance')->where('is_active', true)
            ->orderBy('email')->pluck('email')->unique()->values()->all();
    }
}
