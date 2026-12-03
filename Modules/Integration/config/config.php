<?php

return [
    'integration_key' => env('UNIT_SYNC_INTEGRATION_KEY', 'saflivo'),
    'shared_secret' => env('UNIT_SYNC_SHARED_SECRET', ''),
    'organization_code' => env('UNIT_SYNC_ORGANIZATION_CODE', 'SARADHI'),
    'timestamp_tolerance_seconds' => (int) env('UNIT_SYNC_TIMESTAMP_TOLERANCE', 300),

    // Legacy user/profile synchronization
    'legacy_user_sync_endpoint' => env('NEW_PORTAL_USER_SYNC_ENDPOINT', ''),
    'legacy_profile_photo_sync_endpoint' => env('NEW_PORTAL_PROFILE_PHOTO_SYNC_ENDPOINT', ''),
    'legacy_user_sync_key' => env('LEGACY_SYNC_INTEGRATION_KEY', 'saradhi'),
    'legacy_user_sync_secret' => env('LEGACY_SYNC_SHARED_SECRET', ''),
    'legacy_user_sync_allow_http_local' => (bool) env('LEGACY_SYNC_ALLOW_HTTP_LOCAL', false),
];
