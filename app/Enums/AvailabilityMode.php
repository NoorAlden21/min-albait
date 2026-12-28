<?php

namespace App\Enums;

enum AvailabilityMode: string
{
    case ReadyNow = 'ready_now';
    case Preorder = 'preorder';
    case Both = 'both';

    public function canReadyNow(): bool
    {
        return $this === self::ReadyNow || $this === self::Both;
    }

    /**
     * @return list<string>
     */
    public static function readyNowValues(): array
    {
        return [
            self::ReadyNow->value,
            self::Both->value,
        ];
    }
}
