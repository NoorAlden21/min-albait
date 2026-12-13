<?php

namespace App\Kitchens;

use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use Illuminate\Support\Facades\DB;

class SetKitchenOpen
{
    public function set(Kitchen $kitchen, bool $open): Kitchen
    {
        return DB::transaction(function () use ($kitchen, $open): Kitchen {
            $locked = Kitchen::query()->whereKey($kitchen->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
            }

            if ($locked->status !== KitchenStatus::Approved) {
                throw new ApiException(409, 'kitchen_not_approved', 'لا يمكن فتح المطبخ قبل اعتماده.');
            }

            $locked->is_open_now = $open;
            $locked->save();

            return $locked;
        });
    }
}
