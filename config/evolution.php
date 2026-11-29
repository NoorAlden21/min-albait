<?php

return [

    'base_url' => env('EVOLUTION_BASE_URL'),

    'api_key' => env('EVOLUTION_API_KEY'),

    'instance' => env('EVOLUTION_INSTANCE'),

    'fallback' => env('EVOLUTION_INSTANCE_FALLBACK', ''),

    'timeout' => (int) env('LOYALTY_PHONE_SEND_TIMEOUT', 30),

];
