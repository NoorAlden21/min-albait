<?php

namespace App\Menu;

use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use App\Models\User;

class ApprovedKitchen
{
    public function for(User $user, string $lockedMessage = 'لا يمكن تعديل قائمة الطعام قبل اعتماد المطبخ.'): Kitchen
    {
        $kitchen = $user->kitchen;

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        if ($kitchen->status !== KitchenStatus::Approved) {
            throw new ApiException(409, 'kitchen_not_approved', $lockedMessage);
        }

        return $kitchen;
    }
}
