<?php

return [
    'organization_concurrency_limit' => (int) env('CAMPAIGN_ORG_CONCURRENCY_LIMIT', 2),
    'cost_per_minute_paise' => (int) env('CAMPAIGN_COST_PER_MINUTE_PAISE', 100),
    'revenue_per_minute_paise' => (int) env('CAMPAIGN_REVENUE_PER_MINUTE_PAISE', 150),
    'max_upload_kilobytes' => 10240,
    'max_contacts' => 20000,
];
