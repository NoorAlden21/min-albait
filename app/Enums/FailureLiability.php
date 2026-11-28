<?php

namespace App\Enums;

enum FailureLiability: string
{
    case Customer = 'customer';
    case Kitchen = 'kitchen';
    case Driver = 'driver';
    case Platform = 'platform';
}
