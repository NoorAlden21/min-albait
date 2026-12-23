<?php

namespace App\Kitchens;

use App\Enums\KitchenStatus;
use App\Events\KitchenSubmitted;
use App\Exceptions\ApiException;
use App\Models\City;
use App\Models\Kitchen;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SubmitKitchen
{
    /**
     * @param  array{name_ar: string, bio_ar: ?string, city_id: string, latitude: float|int|string, longitude: float|int|string}  $attributes
     */
    public function create(User $owner, array $attributes): Kitchen
    {
        $city = $this->city($attributes['city_id']);

        if ($owner->kitchen()->withTrashed()->exists()) {
            throw new ApiException(409, 'kitchen_exists', 'لديك مطبخ بالفعل.');
        }

        try {
            $kitchen = Kitchen::query()->create([
                'owner_id' => $owner->id,
                'city_id' => $city->id,
                'name_ar' => $attributes['name_ar'],
                'bio_ar' => $attributes['bio_ar'],
                'latitude' => $attributes['latitude'],
                'longitude' => $attributes['longitude'],
                'status' => KitchenStatus::Pending,
            ]);

            KitchenSubmitted::dispatch($kitchen);

            return $kitchen;
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw new ApiException(409, 'kitchen_exists', 'لديك مطبخ بالفعل.');
            }

            throw $exception;
        }
    }

    /**
     * @param  array{name_ar: string, bio_ar: ?string, city_id: string, latitude: float|int|string, longitude: float|int|string}  $attributes
     */
    public function update(Kitchen $kitchen, array $attributes): Kitchen
    {
        $city = $this->city($attributes['city_id']);

        return DB::transaction(function () use ($kitchen, $attributes, $city): Kitchen {
            $locked = Kitchen::query()->whereKey($kitchen->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
            }

            if (! in_array($locked->status, [KitchenStatus::Pending, KitchenStatus::Rejected], true)) {
                throw new ApiException(409, 'kitchen_locked', 'لا يمكن تعديل المطبخ في هذه الحالة.');
            }

            $locked->name_ar = $attributes['name_ar'];
            $locked->bio_ar = $attributes['bio_ar'];
            $locked->city_id = $city->id;
            $locked->latitude = $attributes['latitude'];
            $locked->longitude = $attributes['longitude'];

            $resubmitted = $locked->status === KitchenStatus::Rejected;

            if ($resubmitted) {
                $locked->status = KitchenStatus::Pending;
            }

            $locked->save();

            if ($resubmitted) {
                KitchenSubmitted::dispatch($locked);
            }

            return $locked;
        });
    }

    private function city(string $publicId): City
    {
        $city = City::query()
            ->where('public_id', $publicId)
            ->where('is_active', true)
            ->first();

        if ($city === null) {
            throw new ApiException(422, 'city_unavailable', 'المدينة غير متاحة.');
        }

        return $city;
    }
}
