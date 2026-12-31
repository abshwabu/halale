<?php

return [
    'minimum_age' => 18,

    'otp' => [
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 5,
    ],

    'selfie_disk' => env('IDENTITY_SELFIE_DISK', 'local'),

    'national_id_provider' => env('NATIONAL_ID_PROVIDER', 'fayda'),

    'providers' => [
        'fayda' => [
            'base_url' => env('FAYDA_API_BASE_URL', 'https://api.fayda.et/v1'),
            'api_key' => env('FAYDA_API_KEY', ''),
            'timeout_seconds' => (int) env('FAYDA_API_TIMEOUT', 10),
        ],
    ],
];
