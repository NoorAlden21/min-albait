<?php

namespace App\Enums;

enum AppRole: string
{
    case Customer = 'customer';
    case Cook = 'cook';
    case Driver = 'driver';
    case Admin = 'admin';
    case Support = 'support';
}
