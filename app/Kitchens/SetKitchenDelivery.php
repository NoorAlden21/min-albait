<?php

namespace App\Kitchens;

use App\Enums\DeliveryMode;
use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use Illuminate\Support\Facades\DB;

class SetKitchenDelivery
{
    public function set(Kitchen $kitchen, DeliveryMode $mode): Kitchen
    {
        return DB::transaction(function () use ($kitchen, $mode): Kitchen {
            $locked = Kitchen::query()->whereKey($kitchen->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
            }

            if ($locked->status !== KitchenStatus::Approved) {
                throw new ApiException(409, 'kitchen_not_approved', 'لا يمكن تغيير التوصيل قبل اعتماد المطبخ.');
            }

            $locked->delivery_mode = $mode;
            $locked->save();

            return $locked;
        });
    }
}
