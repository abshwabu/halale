<?php

return [
    'nonce_ttl_seconds' => 300,

    'android' => [
        'package_name' => env('ANDROID_PACKAGE_NAME', 'com.nikah.app'),
        'cloud_project_number' => env('GOOGLE_PLAY_INTEGRITY_PROJECT_NUMBER', ''),
        'verify_url' => env('GOOGLE_PLAY_INTEGRITY_VERIFY_URL', 'https://playintegrity.googleapis.com/v1'),
        'api_key' => env('GOOGLE_PLAY_INTEGRITY_API_KEY', ''),
    ],

    'ios' => [
        'bundle_id' => env('IOS_BUNDLE_ID', 'com.nikah.app'),
        'team_id' => env('APPLE_TEAM_ID', ''),
        'environment' => env('APPLE_APP_ATTEST_ENV', 'production'),
    ],
];
