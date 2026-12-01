<?php

namespace App\Menu;

use App\Exceptions\ApiException;
use App\Models\Cuisine;
use App\Models\Kitchen;

class SyncKitchenCuisines
{
    /**
     * @param  list<string>  $publicIds
     */
    public function sync(Kitchen $kitchen, array $publicIds): Kitchen
    {
        $publicIds = array_values(array_unique($publicIds));
        $cuisines = Cuisine::query()->whereIn('public_id', $publicIds)->get();

        if ($cuisines->count() !== count($publicIds)) {
            throw new ApiException(422, 'cuisine_unavailable', 'نوع الطعام غير متاح.');
        }

        $kitchen->cuisines()->sync($cuisines->modelKeys());

        return $kitchen;
    }
}
