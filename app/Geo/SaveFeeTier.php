<?php

namespace App\Geo;

use App\Exceptions\ApiException;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SaveFeeTier
{
    /**
     * @param  array{min_km: float|int|string, max_km: float|int|string, fee: int, is_active?: bool}  $attributes
     */
    public function create(City $city, array $attributes): DeliveryFeeTier
    {
        return $this->write(function () use ($city, $attributes): DeliveryFeeTier {
            $this->assertRange($attributes['min_km'], $attributes['max_km']);

            return DeliveryFeeTier::query()->create([
                'city_id' => $city->id,
                'min_km' => $attributes['min_km'],
                'max_km' => $attributes['max_km'],
                'fee' => $attributes['fee'],
                'is_active' => $attributes['is_active'] ?? true,
            ]);
        });
    }

    /**
     * @param  array{min_km?: float|int|string, max_km?: float|int|string, fee?: int, is_active?: bool}  $attributes
     */
    public function update(DeliveryFeeTier $tier, array $attributes): DeliveryFeeTier
    {
        return $this->write(function () use ($tier, $attributes): DeliveryFeeTier {
            $locked = DeliveryFeeTier::query()->whereKey($tier->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new ApiException(404, 'fee_tier_unavailable', 'نطاق التوصيل غير موجود.');
            }

            $min = $attributes['min_km'] ?? $locked->min_km;
            $max = $attributes['max_km'] ?? $locked->max_km;
            $this->assertRange($min, $max);

            $locked->fill($attributes);
            $locked->save();

            return $locked;
        });
    }

    private function assertRange(mixed $min, mixed $max): void
    {
        if (bccomp($this->kilometers($min), $this->kilometers($max), 2) >= 0) {
            throw new ApiException(422, 'fee_tier_range', 'النطاق غير صالح.');
        }

        if (bccomp($this->kilometers($max), '8.00', 2) === 1) {
            throw new ApiException(422, 'fee_tier_range', 'النطاق غير صالح.');
        }
    }

    private function kilometers(mixed $value): string
    {
        return bcadd((string) $value, '0', 2);
    }

    /**
     * @param  callable(): DeliveryFeeTier  $callback
     */
    private function write(callable $callback): DeliveryFeeTier
    {
        try {
            return DB::transaction($callback);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23P01') {
                throw new ApiException(422, 'fee_tier_overlap', 'لا تتداخل نطاقات التوصيل.');
            }

            throw $exception;
        }
    }
}
