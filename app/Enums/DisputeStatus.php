<?php

namespace App\Enums;

enum DisputeStatus: string
{
    case Open = 'open';
    case Investigating = 'investigating';
    case Resolved = 'resolved';
    case Rejected = 'rejected';
}
