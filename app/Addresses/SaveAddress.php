<?php

namespace App\Addresses;

use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\City;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveAddress
{
    /**
     * @param  array{city_id: string, street_text: string, building_notes: ?string, label: ?string, latitude: float|int|string, longitude: float|int|string, is_default?: bool}  $attributes
     */
    public function create(User $user, array $attributes): Address
    {
        $city = $this->city($attributes['city_id']);
        $isDefault = $attributes['is_default'] ?? ! $user->addresses()->exists();

        return DB::transaction(function () use ($user, $attributes, $city, $isDefault): Address {
            if ($isDefault) {
                $this->clearDefault($user);
            }

            return Address::query()->create([
                'user_id' => $user->id,
                'city_id' => $city->id,
                'label' => $attributes['label'],
                'street_text' => $attributes['street_text'],
                'building_notes' => $attributes['building_notes'],
                'latitude' => $attributes['latitude'],
                'longitude' => $attributes['longitude'],
                'is_default' => $isDefault,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, Address $address, array $attributes): Address
    {
        return DB::transaction(function () use ($user, $address, $attributes): Address {
            $locked = Address::query()->whereKey($address->id)->lockForUpdate()->first();

            if ($locked === null || $locked->user_id !== $user->id) {
                throw new ApiException(404, 'address_not_found', 'العنوان غير موجود.');
            }

            if (array_key_exists('city_id', $attributes)) {
                $locked->city_id = $this->city($attributes['city_id'])->id;
            }

            if (array_key_exists('label', $attributes)) {
                $locked->label = $attributes['label'];
            }

            if (array_key_exists('street_text', $attributes)) {
                $locked->street_text = $attributes['street_text'];
            }

            if (array_key_exists('building_notes', $attributes)) {
                $locked->building_notes = $attributes['building_notes'];
            }

            if (array_key_exists('latitude', $attributes)) {
                $locked->latitude = $attributes['latitude'];
            }

            if (array_key_exists('longitude', $attributes)) {
                $locked->longitude = $attributes['longitude'];
            }

            if (array_key_exists('is_default', $attributes) && $attributes['is_default'] === true) {
                $this->clearDefault($user, $locked->id);
                $locked->is_default = true;
            }

            if (array_key_exists('is_default', $attributes) && $attributes['is_default'] === false) {
                $locked->is_default = false;
            }

            $locked->save();

            return $locked;
        });
    }

    private function clearDefault(User $user, ?int $exceptId = null): void
    {
        Address::query()
            ->where('user_id', $user->id)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }

    private function city(mixed $publicId): City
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
