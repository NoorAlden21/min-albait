<?php

namespace App\Enums;

enum DocumentKind: string
{
    case NationalId = 'national_id';
    case KitchenInspection = 'kitchen_inspection';
    case PackagingSample = 'packaging_sample';
}
