<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AvailabilityMode;
use App\Enums\DeliveryMode;
use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\KitchenApplicationRequest;
use App\Http\Requests\Api\V1\SetKitchenDeliveryRequest;
use App\Http\Requests\Api\V1\SetKitchenOpenRequest;
use App\Http\Requests\Api\V1\SetKitchenPreordersRequest;
use App\Http\Requests\Api\V1\UpdateKitchenPhotosRequest;
use App\Http\Resources\KitchenResource;
use App\Http\Resources\PublicKitchenResource;
use App\Images\KitchenPhotos;
use App\Kitchens\SetKitchenDelivery;
use App\Kitchens\SetKitchenOpen;
use App\Kitchens\SetKitchenPreorders;
use App\Kitchens\SubmitKitchen;
use App\Menu\ApprovedKitchen;
use App\Models\City;
use App\Models\Cuisine;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\Order;
use App\Models\User;
use App\Orders\QuoteDelivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KitchenController extends Controller
{
    public function catalog(Request $request, QuoteDelivery $quotes): JsonResponse
    {
        $address = $quotes->defaultAddress($this->owner($request));
        $kitchens = $this->approvedKitchens();
        $this->applyCatalogFilters($request, $kitchens);

        $visible = $kitchens->get()
            ->filter(fn (Kitchen $kitchen): bool => $kitchen->city_id === $address->city_id && $quotes->withinRange($kitchen, $address))
            ->values();

        return response()->json([
            'data' => PublicKitchenResource::collection($visible)->resolve(),
        ]);
    }

    public function catalogShow(Request $request, string $publicId, QuoteDelivery $quotes): PublicKitchenResource
    {
        $kitchen = $this->approvedKitchens()
            ->where('public_id', $publicId)
            ->first();

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        $address = $quotes->defaultAddress($this->owner($request));

        if ($kitchen->city_id !== $address->city_id || ! $quotes->withinRange($kitchen, $address)) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        $kitchen->setAttribute('delivery_fee', $quotes->quote($kitchen, $address)['fee']);

        return new PublicKitchenResource($kitchen);
    }

    public function show(Request $request): KitchenResource
    {
        return $this->resource($this->kitchen($this->owner($request)));
    }

    public function store(KitchenApplicationRequest $request, SubmitKitchen $kitchens): JsonResponse
    {
        $kitchen = $kitchens->create($this->owner($request), $this->payload($request));

        return $this->resource($kitchen)->response()->setStatusCode(201);
    }

    public function update(KitchenApplicationRequest $request, SubmitKitchen $kitchens): KitchenResource
    {
        $kitchen = $kitchens->update($this->kitchen($this->owner($request)), $this->payload($request));

        return $this->resource($kitchen);
    }

    public function photos(UpdateKitchenPhotosRequest $request, ApprovedKitchen $kitchens, KitchenPhotos $photos): KitchenResource
    {
        $kitchen = $photos->update(
            $kitchens->for($this->owner($request), 'لا يمكن تعديل صور المطبخ قبل اعتماده.'),
            $request,
        );

        return $this->resource($kitchen);
    }

    public function open(SetKitchenOpenRequest $request, ApprovedKitchen $kitchens, SetKitchenOpen $open): KitchenResource
    {
        $kitchen = $open->set(
            $kitchens->for($this->owner($request), 'لا يمكن فتح المطبخ قبل اعتماده.'),
            $request->boolean('is_open_now'),
        );

        return $this->resource($kitchen);
    }

    public function delivery(SetKitchenDeliveryRequest $request, ApprovedKitchen $kitchens, SetKitchenDelivery $delivery): KitchenResource
    {
        $kitchen = $delivery->set(
            $kitchens->for($this->owner($request), 'لا يمكن تغيير التوصيل قبل اعتماد المطبخ.'),
            DeliveryMode::from($request->validated('delivery_mode')),
        );

        return $this->resource($kitchen);
    }

    public function preorders(SetKitchenPreordersRequest $request, ApprovedKitchen $kitchens, SetKitchenPreorders $preorders): KitchenResource
    {
        $kitchen = $preorders->set(
            $kitchens->for($this->owner($request), 'لا يمكن تعديل الطلبات المجدولة قبل اعتماد المطبخ.'),
            $request->boolean('accepts_preorders'),
        );

        return $this->resource($kitchen);
    }

    public function wallet(Request $request, ApprovedKitchen $kitchens): JsonResponse
    {
        $kitchen = $kitchens->for($this->owner($request), 'لا يمكن عرض المحفظة قبل اعتماد المطبخ.');
        $wallet = $kitchen->wallet;

        if (! $wallet instanceof KitchenWallet) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return response()->json([
            'balance' => $wallet->balance,
            'currency' => $wallet->currency,
            'reserved_commission' => $this->reservedCommission($kitchen),
        ]);
    }

    private function reservedCommission(Kitchen $kitchen): string
    {
        $reserved = Order::query()
            ->where('kitchen_id', $kitchen->id)
            ->whereIn('status', OrderStatus::reservingCommission())
            ->sum('commission_amount');

        return bcadd(is_numeric($reserved) ? (string) $reserved : '0', '0', 2);
    }

    private function owner(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }

    /**
     * @return array{name_ar: string, bio_ar: ?string, city_id: string, latitude: float|int|string, longitude: float|int|string}
     */
    private function payload(KitchenApplicationRequest $request): array
    {
        $payload = $request->safe()->only([
            'name_ar',
            'bio_ar',
            'city_id',
            'latitude',
            'longitude',
        ]);
        $payload['bio_ar'] ??= null;

        return $payload;
    }

    private function kitchen(User $user): Kitchen
    {
        $kitchen = $user->kitchen;

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $kitchen;
    }

    /**
     * @return Builder<Kitchen>
     */
    private function approvedKitchens(): Builder
    {
        return Kitchen::query()
            ->where('status', KitchenStatus::Approved)
            ->with(['city', 'cuisines', 'owner'])
            ->withExists(['dishes as has_ready_now' => function ($query): void {
                $query->where('is_active', true)
                    ->whereIn('availability', AvailabilityMode::readyNowValues());
            }])
            ->withMin(['dishes as prep_minutes' => function ($query): void {
                $query->where('is_active', true)
                    ->whereIn('availability', AvailabilityMode::readyNowValues())
                    ->whereNotNull('prep_minutes');
            }], 'prep_minutes')
            ->orderBy('name_ar')
            ->orderBy('id');
    }

    /**
     * @param  Builder<Kitchen>  $kitchens
     */
    private function applyCatalogFilters(Request $request, Builder $kitchens): void
    {
        $filters = $request->validate([
            'city_id' => ['sometimes', 'uuid'],
            'cuisine_id' => ['sometimes', 'uuid'],
            'is_open_now' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
            'ready_now' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
        ]);

        if (is_string($filters['city_id'] ?? null)) {
            $kitchens->where('city_id', $this->activeCity($filters['city_id'])->id);
        }

        if (is_string($filters['cuisine_id'] ?? null)) {
            $cuisineId = $this->cuisine($filters['cuisine_id'])->id;
            $kitchens->whereHas('cuisines', fn ($query) => $query->whereKey($cuisineId));
        }

        if (is_string($filters['is_open_now'] ?? null)) {
            $kitchens->where('is_open_now', in_array($filters['is_open_now'], ['1', 'true'], true));
        }

        if (is_string($filters['ready_now'] ?? null) && in_array($filters['ready_now'], ['1', 'true'], true)) {
            $kitchens->whereHas('dishes', function ($query): void {
                $query->where('is_active', true)
                    ->whereIn('availability', AvailabilityMode::readyNowValues());
            });
        }
    }

    private function cuisine(string $publicId): Cuisine
    {
        $cuisine = Cuisine::query()->where('public_id', $publicId)->first();

        if ($cuisine === null) {
            throw new ApiException(422, 'cuisine_unavailable', 'نوع الطعام غير متاح.');
        }

        return $cuisine;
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

    private function resource(Kitchen $kitchen): KitchenResource
    {
        $kitchen->load(['city', 'latestVerification', 'cuisines']);

        return new KitchenResource($kitchen);
    }
}
