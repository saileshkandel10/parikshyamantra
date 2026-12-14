<?php
// Payment gateway configuration (Phase 9). Gateways stay DISABLED until
// merchant credentials are present in the environment AND the matching
// finance-settings toggle is on. Manual bank/eSewa/Khalti transfer with
// proof verification is the primary, always-available method.
// Never commit real secrets; set these in Vercel/host env only.
return [
    'esewa' => [
        'product_code' => env('ESEWA_PRODUCT_CODE'),
        'secret' => env('ESEWA_SECRET_KEY'),
        'form_url' => env('ESEWA_FORM_URL', 'https://rc-epay.esewa.com.np/api/epay/main/v2/form'),
        'status_url' => env('ESEWA_STATUS_URL', 'https://rc.esewa.com.np/api/epay/transaction/status/'),
    ],
    'khalti' => [
        'secret' => env('KHALTI_SECRET_KEY'),
        'initiate_url' => env('KHALTI_INITIATE_URL', 'https://dev.khalti.com/api/v2/epayment/initiate/'),
        'lookup_url' => env('KHALTI_LOOKUP_URL', 'https://dev.khalti.com/api/v2/epayment/lookup/'),
    ],
    'fonepay' => [
        'merchant_code' => env('FONEPAY_MERCHANT_CODE'),
        'secret' => env('FONEPAY_SECRET_KEY'),
        'api_url' => env('FONEPAY_API_URL'),
    ],
];
