<?php

return [

    /*
    | LOYALTY_PHONE_DRIVER is the name already set on Render.
    | SMS_DRIVER remains the local fallback.
    */
    'driver' => env('LOYALTY_PHONE_DRIVER', env('SMS_DRIVER', 'log')),

];
