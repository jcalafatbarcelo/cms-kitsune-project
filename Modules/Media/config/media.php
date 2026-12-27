<?php

return [
    'disk' => env('MEDIA_DISK', 'media'),
    'pagination' => ['per_page' => 25],
    'locks' => ['ttl' => 60, 'wait' => 5],

    'limits' => [
        'file_bytes' => 3 * 1024 * 1024,
        'total_bytes' => 30 * 1024 * 1024,
        'files' => 20,
        'min_width' => 1,
        'min_height' => 1,
        'max_width' => 5000,
        'max_height' => 5000,
        'max_pixels' => 25_000_000,
    ],

    'formats' => ['jpg', 'png', 'webp', 'gif'],
];
