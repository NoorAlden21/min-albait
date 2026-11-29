<?php

namespace Tests\Fakes;

use App\Contracts\SmsSender;
use RuntimeException;

class RecordingSmsSender implements SmsSender
{
    /** @var list<array{phone: string, message: string}> */
    public array $messages = [];

    public function send(string $phone, string $message): void
    {
        $this->messages[] = [
            'phone' => $phone,
            'message' => $message,
        ];
    }

    public function latestCode(): string
    {
        $message = $this->messages[array_key_last($this->messages)]['message'] ?? '';

        if (preg_match('/(\d{6})$/', $message, $matches) !== 1) {
            throw new RuntimeException('The SMS did not end with a 6 digit code.');
        }

        return $matches[1];
    }
}
