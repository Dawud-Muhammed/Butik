<?php

return [
    'demo' => env('BUTIK_DEMO', true),
    'demo_skip_otp' => env('BUTIK_DEMO_SKIP_OTP', false),
    'demo_password' => env('APP_ENV') === 'demo'
        ? env('HOSTED_DEMO_PASSWORD')
        : env('BUTIK_DEMO_PASSWORD', 'ButikDemo!26'),
    'owner_email' => env('BUTIK_OWNER_EMAIL'),
    'owner_password' => env('BUTIK_OWNER_PASSWORD'),
    'owner_name' => env('BUTIK_OWNER_NAME', 'Shop owner'),
];
