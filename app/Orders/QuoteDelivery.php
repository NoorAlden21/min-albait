<?php

namespace App\Orders;

use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\Kitchen;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class QuoteDelivery
{
    public function defaultAddress(User $customer): Address
    {
        if (! $customer->addresses()->exists()) {
            throw new ApiException(422, 'address_required', 'أضف عنوان توصيل أولاً.');
        }

        $address = Address::query()
            ->where('user_id', $customer->id)
            ->where('is_default', true)
            ->first();

        if ($address === null) {
            throw new ApiException(422, 'address_required', 'اختر عنوان التوصيل.');
        }

        return $address->load('city');
    }

    public function pricedMeters(Kitchen $kitchen, Address $address): int
    {
        $multiplier = $this->setting('osrm_fallback_multiplier', '1.4');
        $meters = DB::scalar(
            'select ROUND(ST_Distance(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) * ?::numeric)::integer from kitchens where id = ?',
            [$address->longitude, $address->latitude, $multiplier, $kitchen->id],
        );

        return (int) $meters;
    }

    public function fee(Kitchen $kitchen, int $meters): string
    {
        if ($meters >= $this->maxMeters()) {
            throw new ApiException(422, 'delivery_unavailable', 'لا يوجد توصيل لهذه المسافة.');
        }

        $fee = DB::scalar(
            'select fee from delivery_fee_tiers where city_id = ? and is_active and ?::numeric >= min_km * 1000 and ?::numeric < max_km * 1000 limit 1',
            [$kitchen->city_id, $meters, $meters],
        );

        if ($fee === null) {
            throw new ApiException(422, 'delivery_unavailable', 'لا يوجد توصيل لهذه المسافة.');
        }

        return bcadd((string) $fee, '0', 2);
    }

    /**
     * @return array{meters: int, fee: string}
     */
    public function quote(Kitchen $kitchen, Address $address): array
    {
        $meters = $this->pricedMeters($kitchen, $address);

        return [
            'meters' => $meters,
            'fee' => $this->fee($kitchen, $meters),
        ];
    }

    public function withinRange(Kitchen $kitchen, Address $address): bool
    {
        return $this->pricedMeters($kitchen, $address) < $this->maxMeters();
    }

    public function maxMeters(): int
    {
        return (int) $this->setting('max_delivery_meters', '8000');
    }

    public function multiplier(): string
    {
        return $this->setting('osrm_fallback_multiplier', '1.4');
    }

    private function setting(string $key, string $fallback): string
    {
        $value = DB::table('app_settings')->where('key', $key)->value('value');

        if (! is_string($value) || ! is_numeric($value)) {
            return $fallback;
        }

        return $value;
    }
}
