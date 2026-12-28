<?php

namespace App\Kitchens;

use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use Illuminate\Support\Facades\DB;

class SetKitchenPreorders
{
    public function set(Kitchen $kitchen, bool $accepts): Kitchen
    {
        return DB::transaction(function () use ($kitchen, $accepts): Kitchen {
            $locked = Kitchen::query()->whereKey($kitchen->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
            }

            if ($locked->status !== KitchenStatus::Approved) {
                throw new ApiException(409, 'kitchen_not_approved', 'لا يمكن تعديل الطلبات المجدولة قبل اعتماد المطبخ.');
            }

            $locked->accepts_preorders = $accepts;
            $locked->save();

            return $locked;
        });
    }
}
