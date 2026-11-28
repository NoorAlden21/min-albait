<?php

namespace App\Enums;

enum OrderType: string
{
    case ReadyNow = 'ready_now';
    case Scheduled = 'scheduled';
}
