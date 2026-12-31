<?php

return [
    // Private disk only — originals must never be stored on a public disk.
    'disk' => env('PHOTO_STORAGE_DISK', 'local'),

    // Short-lived signed URL lifetime in seconds (2 minutes).
    'signed_url_ttl_seconds' => (int) env('PHOTO_SIGNED_URL_TTL_SECONDS', 120),

    'max_photos_per_seeker' => 5,
];
