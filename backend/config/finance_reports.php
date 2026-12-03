<?php

$recipients = array_filter(array_map(
    'trim',
    explode(',', (string) env('FINANCE_MONTHLY_REPORT_RECIPIENTS', '')),
));

return [
    'recipients' => array_values(array_unique($recipients)),
    'dispatch_retry_after_hours' => 24,
];
