<?php

return [

    'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),

    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 60),

    'templates' => [
        'رمز التحقق الخاص بك هو: {code}',
        'رمز من البيت: {code}',
        'استخدم هذا الرمز للدخول: {code}',
    ],

];
