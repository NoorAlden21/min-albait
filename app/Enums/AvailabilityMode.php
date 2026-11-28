<?php

namespace App\Enums;

enum AvailabilityMode: string
{
    case ReadyNow = 'ready_now';
    case Preorder = 'preorder';
    case Both = 'both';
}
