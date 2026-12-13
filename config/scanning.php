<?php

return [
    // IP addresses or CIDR ranges allowed to open the admin page (comma separated in .env).
    'admin_ips' => array_values(array_filter(array_map('trim', explode(',', env('ADMIN_ALLOWED_IPS', '127.0.0.1,::1'))))),

    // Shortest time between two accepted label scans. Stops accidental double reads.
    'min_gap_ms' => (int) env('SCAN_MIN_GAP_MS', 1500),

    'timezone' => env('SCAN_TIMEZONE', 'Asia/Manila'),
];
