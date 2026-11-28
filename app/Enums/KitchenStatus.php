<?php

namespace App\Enums;

enum KitchenStatus: string
{
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Suspended = 'suspended';
    case Rejected = 'rejected';
}
