<?php

return [
    'office_lat' => (float) env('OFFICE_LAT', -6.423759031428943),
    'office_lng' => (float) env('OFFICE_LNG', 106.82522094526415),

    'radius' => (int) env('OFFICE_RADIUS', 100),

    'max_accuracy' => (int) env('MAX_GPS_ACCURACY', 50),

    'allow_mock' => (bool) env('ALLOW_MOCK_LOCATION', false),

    'work_start'     => env('WORK_START', '07:30'),
    'work_end'       => env('WORK_END', '16:00'),
    'late_tolerance' => (int) env('LATE_TOLERANCE', 0),

    'qr_ttl'         => (int) env('QR_TTL', 30),
    'qr_display_key' => env('QR_DISPLAY_KEY', ''),
    'require_qr'     => (bool) env('REQUIRE_QR', true),

    'block_mode' => (bool) env('BLOCK_ROOTED', true),
    'block_emulator' => (bool) env('BLOCK_EMULATOR', false),
    'block_dev_mode' => (bool) env('BLOCK_DEV_MODE', false),
];
