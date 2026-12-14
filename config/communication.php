<?php
return [
    'sms' => [
        // log (default, local only) | sparrow | aakash — real drivers are
        // used only when their credentials below are present.
        'driver' => env('SMS_DRIVER', 'log'),
        'sparrow' => [
            'token' => env('SPARROW_TOKEN'),
            'from' => env('SPARROW_FROM'),
        ],
        'aakash' => [
            'auth_token' => env('AAKASH_AUTH_TOKEN'),
        ],
    ],
];
