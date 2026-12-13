<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Geo\SaveFeeTier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCityRequest;
use App\Http\Requests\Api\V1\StoreFeeTierRequest;
use App\Http\Requests\Api\V1\UpdateCityRequest;
use App\Http\Requests\Api\V1\UpdateFeeTierRequest;
use App\Http\Resources\AdminCityResource;
use App\Http\Resources\DeliveryFeeTierResource;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use Illuminate\Http\JsonResponse;

class AdminCityController extends Controller
{
    public function index(): JsonResponse
    {
        $cities = City::query()->orderBy('name_ar')->orderBy('id')->get();

        return response()->json([
            'data' => AdminCityResource::collection($cities)->resolve(),
        ]);
    }

    public function store(StoreCityRequest $request): JsonResponse
    {
        $name = $this->name($request->validated('name_ar'));
        $this->assertNameAvailable($name, null);

        $city = City::query()->create([
            'name_ar' => $name,
            'name_en' => $request->validated('name_en'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return (new AdminCityResource($city))->response()->setStatusCode(201);
    }

    public function update(UpdateCityRequest $request, string $publicId): AdminCityResource
    {
        $city = $this->city($publicId);
        $attributes = $request->safe()->only(['name_ar', 'name_en', 'is_active']);

        if (array_key_exists('name_ar', $attributes)) {
            $attributes['name_ar'] = $this->name($attributes['name_ar']);
            $this->assertNameAvailable($attributes['name_ar'], $city);
        }

        $city->fill($attributes);
        $city->save();

        return new AdminCityResource($city);
    }

    public function tiers(string $publicId): JsonResponse
    {
        $city = $this->city($publicId);
        $tiers = $city->deliveryFeeTiers()->orderBy('min_km')->orderBy('id')->get();

        return response()->json([
            'data' => DeliveryFeeTierResource::collection($tiers)->resolve(),
        ]);
    }

    public function storeTier(StoreFeeTierRequest $request, string $publicId, SaveFeeTier $tiers): JsonResponse
    {
        $tier = $tiers->create($this->city($publicId), [
            'min_km' => $request->validated('min_km'),
            'max_km' => $request->validated('max_km'),
            'fee' => $request->validated('fee'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return (new DeliveryFeeTierResource($tier))->response()->setStatusCode(201);
    }

    public function updateTier(UpdateFeeTierRequest $request, string $publicId, SaveFeeTier $tiers): DeliveryFeeTierResource
    {
        return new DeliveryFeeTierResource($tiers->update(
            $this->tier($publicId),
            $request->safe()->only(['min_km', 'max_km', 'fee', 'is_active']),
        ));
    }

    private function city(string $publicId): City
    {
        $city = City::query()->where('public_id', $publicId)->first();

        if ($city === null) {
            throw new ApiException(404, 'city_unavailable', 'المدينة غير متاحة.');
        }

        return $city;
    }

    private function tier(string $publicId): DeliveryFeeTier
    {
        $tier = DeliveryFeeTier::query()->where('public_id', $publicId)->first();

        if ($tier === null) {
            throw new ApiException(404, 'fee_tier_unavailable', 'نطاق التوصيل غير موجود.');
        }

        return $tier;
    }

    private function assertNameAvailable(string $name, ?City $ignore): void
    {
        $taken = City::query()
            ->where('name_ar', $name)
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->id))
            ->exists();

        if ($taken) {
            throw new ApiException(409, 'city_exists', 'المدينة موجودة.');
        }
    }

    private function name(mixed $name): string
    {
        return trim((string) $name);
    }
}
