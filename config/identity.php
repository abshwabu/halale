<?php

return [
    'minimum_age' => 18,

    'otp' => [
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 5,
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'android_gateway' => [
            // 'smsgate' (android-sms-gateway / SMSGate) or 'traccar' (Traccar SMS Gateway)
            'format' => env('ANDROID_SMS_GATEWAY_FORMAT', 'smsgate'),
            'url' => env('ANDROID_SMS_GATEWAY_URL', 'http://127.0.0.1:8080/message'),
            'username' => env('ANDROID_SMS_GATEWAY_USERNAME', ''),
            'password' => env('ANDROID_SMS_GATEWAY_PASSWORD', ''),
            'token' => env('ANDROID_SMS_GATEWAY_TOKEN', ''),
            'timeout_seconds' => (int) env('ANDROID_SMS_GATEWAY_TIMEOUT', 10),
        ],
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
