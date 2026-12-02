<?php

return [
    // Select a provider by binding its name in AppServiceProvider.
    'default_provider' => env('PAYMENT_PROVIDER', 'stripe'),
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
];
