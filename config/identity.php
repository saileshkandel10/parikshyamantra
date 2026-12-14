<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super Admin bootstrap (php artisan app:create-super-admin --from-env)
    |--------------------------------------------------------------------------
    | Used ONLY by the explicit artisan command. There is no public
    | Super Admin registration. Leave empty in production after bootstrap
    | and remove the password from the environment.
    */
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo accounts (testing only — OFF by default)
    |--------------------------------------------------------------------------
    | When enabled, low-privilege demo accounts (student/teachers/
    | reviewer/institution/manager — never Admin/Super Admin) plus
    | labeled demo course/test content are created idempotently and
    | listed on the login page. Disable before real users:
    | DEMO_ACCOUNTS_ENABLED=false and redeploy.
    */
    'demo' => [
        'enabled' => env('DEMO_ACCOUNTS_ENABLED', false),
        'password' => env('DEMO_ACCOUNT_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mobile OTP / SMS delivery
    |--------------------------------------------------------------------------
    | driver "log": codes are written to the application log (local
    | development only — never use in production). Production must set
    | SMS_DRIVER to a real gateway integration (added when credentials are
    | provided) with the keys below. Codes are never returned over HTTP.
    */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'api_key' => env('SMS_API_KEY'),
        'api_secret' => env('SMS_API_SECRET'),
        'sender_id' => env('SMS_SENDER_ID', 'ParikshyaMantra'),
        'otp_expiry_minutes' => (int) env('SMS_OTP_EXPIRY_MINUTES', 10),
        'otp_max_attempts' => (int) env('SMS_OTP_MAX_ATTEMPTS', 5),
    ],

];
