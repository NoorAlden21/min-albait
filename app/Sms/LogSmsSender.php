<?php

namespace App\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class LogSmsSender implements SmsSender
{
    public function __construct(?string $environment = null)
    {
        $environment ??= app()->environment();

        if ($environment === 'production') {
            throw new RuntimeException('The log SMS driver cannot run in production.');
        }
    }

    public function send(string $phone, string $message): void
    {
        Log::info('sms.sent', [
            'phone' => $phone,
            'message' => $message,
        ]);
    }
}
