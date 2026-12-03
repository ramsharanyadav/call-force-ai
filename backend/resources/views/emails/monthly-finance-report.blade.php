<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Monthly finance report</title>
</head>
<body style="font-family: Arial, sans-serif; color: #19352b; line-height: 1.5;">
    <h1>Call Force AI — Monthly Finance Report</h1>
    <p>Reporting period: <strong>{{ $periodLabel }}</strong></p>

    <table role="presentation" cellpadding="8" cellspacing="0" style="border-collapse: collapse; margin: 20px 0;">
        <tr><th align="left">Calls</th><td>{{ number_format($callsCount) }}</td></tr>
        <tr><th align="left">Revenue</th><td>{{ $revenue }}</td></tr>
        <tr><th align="left">Cost</th><td>{{ $cost }}</td></tr>
        <tr><th align="left">Profit / loss</th><td>{{ $profit }}</td></tr>
    </table>

    <h2>Organization totals</h2>
    <table cellpadding="8" cellspacing="0" border="1" style="border-collapse: collapse; border-color: #dce6df; width: 100%;">
        <thead>
            <tr>
                <th align="left">Organization</th>
                <th align="right">Calls</th>
                <th align="right">Revenue</th>
                <th align="right">Cost</th>
                <th align="right">Profit / loss</th>
                <th align="right">Margin</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($organizations as $organization)
                <tr>
                    <td>{{ $organization['organization_name'] }}</td>
                    <td align="right">{{ number_format($organization['calls_count']) }}</td>
                    <td align="right">{{ $organization['revenue'] }}</td>
                    <td align="right">{{ $organization['cost'] }}</td>
                    <td align="right">{{ $organization['profit'] }}</td>
                    <td align="right">{{ $organization['margin'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No calls were recorded in this reporting period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p style="color: #728078; font-size: 12px; margin-top: 24px;">All currency values are formatted from integer paise in the call ledger.</p>
</body>
</html>
