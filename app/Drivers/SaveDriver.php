<?php

namespace App\Drivers;

use App\Exceptions\ApiException;
use App\Models\City;
use App\Models\Driver;
use App\Models\User;

class SaveDriver
{
    /**
     * @param  array{city_id: string, vehicle_type?: ?string, max_order_cash?: int, is_online?: bool}  $attributes
     */
    public function create(User $user, array $attributes): Driver
    {
        if ($user->driver !== null) {
            throw new ApiException(409, 'driver_exists', 'لديك ملف سائق.');
        }

        $driver = Driver::query()->create([
            'user_id' => $user->id,
            'city_id' => $this->activeCity($attributes['city_id'])->id,
            'vehicle_type' => $attributes['vehicle_type'] ?? null,
            'max_order_cash' => $attributes['max_order_cash'] ?? 0,
            'is_online' => $attributes['is_online'] ?? false,
        ]);

        return $driver->load('city');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Driver $driver, array $attributes): Driver
    {
        if (array_key_exists('city_id', $attributes) && is_string($attributes['city_id'])) {
            $driver->city_id = $this->activeCity($attributes['city_id'])->id;
        }

        if (array_key_exists('vehicle_type', $attributes)) {
            $driver->vehicle_type = $attributes['vehicle_type'];
        }

        if (array_key_exists('max_order_cash', $attributes)) {
            $driver->max_order_cash = $attributes['max_order_cash'];
        }

        if (array_key_exists('is_online', $attributes)) {
            $driver->is_online = $attributes['is_online'];
        }

        $driver->save();

        return $driver->load('city');
    }

    private function activeCity(string $publicId): City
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
