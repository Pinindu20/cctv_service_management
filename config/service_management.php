<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Company & Operational Defaults
    |--------------------------------------------------------------------------
    */
    'company_name' => env('APP_NAME', 'CCTV Service Management'),

    'display_timezone' => env('APP_TIMEZONE', 'Asia/Colombo'),

    'tracking_storage_timezone' => 'UTC',

    'scheduling' => [
        'max_appointment_proposals' => 3,
    ],

    'storage' => [
        'public_disk' => 'public',
        'private_disk' => 'private',
        'max_upload_kb' => 10240, // 10 MB
        'allowed_attachment_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4', 'mov'],
    ],

    'tracking' => [
        'retention_days' => (int) env('TRACKING_RETENTION_DAYS', 90),
        'batch_max_points' => 50,
        'update_interval_seconds' => (int) env('TRACKING_UPDATE_INTERVAL_SECONDS', 15),
        'stale_threshold_minutes' => (int) env('TRACKING_STALE_THRESHOLD_MINUTES', 10),
        'max_future_drift_seconds' => 300,
        'max_update_age_minutes' => (int) env('TRACKING_MAX_UPDATE_AGE_MINUTES', 60),
        'session_expiry_hours' => (int) env('TRACKING_SESSION_EXPIRY_HOURS', 12),
        'approaching_window_minutes' => (int) env('TRACKING_APPROACHING_WINDOW_MINUTES', 120),
    ],

    'admin' => [
        'name' => env('ADMIN_NAME'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],
];
