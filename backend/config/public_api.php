<?php

/*
 * The API that customers' own developers use, with its documentation. It has its own address so it can be
 * limited, moved or switched off without touching the app.
 */
$url = rtrim((string) env('PUBLIC_API_URL', 'http://developers.localhost:8080'), '/');

return [
    'url' => $url,
    'host' => parse_url($url, PHP_URL_HOST),

    /** Shown in the documentation. */
    'support_email' => env('PUBLIC_API_SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS', 'hello@example.com')),

    'requests_per_minute' => 120,
    /** All keys from one address together, so a wrong key cannot be guessed at speed. */
    'requests_per_minute_per_ip' => 600,
    'batch_size' => 100,

    /** What a key may do, and the permissions its owner needs as well. */
    'abilities' => [
        'customers:read' => ['view_customers'],
        'customers:write' => ['create_customers', 'update_customers'],
    ],
];
