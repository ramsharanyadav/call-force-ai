<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

class MonthlyFinanceReportMail extends Mailable
{
    use Queueable;

    /** @param array<string, mixed> $report */
    public function __construct(
        public readonly array $report,
        public readonly string $periodLabel,
    ) {}

    public function build(): static
    {
        return $this->subject('Call Force AI finance report — '.$this->periodLabel)
            ->view('emails.monthly-finance-report', [
                'periodLabel' => $this->periodLabel,
                'callsCount' => $this->report['calls_count'],
                'revenue' => $this->formatPaise($this->report['revenue_paise']),
                'cost' => $this->formatPaise($this->report['cost_paise']),
                'profit' => $this->formatPaise($this->report['profit_paise']),
                'organizations' => array_map(fn (array $organization): array => [
                    ...$organization,
                    'cost' => $this->formatPaise($organization['cost_paise']),
                    'revenue' => $this->formatPaise($organization['revenue_paise']),
                    'profit' => $this->formatPaise($organization['profit_paise']),
                    'margin' => $organization['margin_bps'] === null
                        ? '—'
                        : $this->formatBasisPoints($organization['margin_bps']),
                ], $this->report['organizations']),
            ]);
    }

    private function formatPaise(int $amount): string
    {
        $absolute = abs($amount);
        $rupees = number_format(intdiv($absolute, 100));
        $paise = str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return ($amount < 0 ? '-' : '').'₹'.$rupees.'.'.$paise;
    }

    private function formatBasisPoints(int $basisPoints): string
    {
        $absolute = abs($basisPoints);
        $whole = intdiv($absolute, 100);
        $fraction = str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return ($basisPoints < 0 ? '-' : '').$whole.'.'.$fraction.'%';
    }
}
