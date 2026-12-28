<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AvailabilityMode;
use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDishRequest;
use App\Http\Requests\Api\V1\UpdateDishRequest;
use App\Http\Resources\DishResource;
use App\Images\DishPhoto;
use App\Menu\ApprovedKitchen;
use App\Menu\SaveDish;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\User;
use App\Orders\QuoteDelivery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class DishController extends Controller
{
    public function index(Request $request, ApprovedKitchen $kitchens): JsonResponse
    {
        $dishes = $this->dishes($kitchens->for($this->owner($request)));

        return response()->json([
            'data' => DishResource::collection($dishes)->resolve(),
        ]);
    }

    public function kitchen(Request $request, string $publicId, QuoteDelivery $quotes): JsonResponse
    {
        $kitchen = Kitchen::query()
            ->where('public_id', $publicId)
            ->where('status', KitchenStatus::Approved)
            ->first();

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        $customer = $request->user();

        if (! $customer instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        $address = $quotes->defaultAddress($customer);

        if ($kitchen->city_id !== $address->city_id || ! $quotes->withinRange($kitchen, $address)) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        $readyNow = $this->readyNowFilter($request);

        return response()->json([
            'data' => DishResource::collection($this->dishes($kitchen, activeOnly: true, readyNow: $readyNow))->resolve(),
        ]);
    }

    public function store(StoreDishRequest $request, ApprovedKitchen $kitchens, SaveDish $dishes, DishPhoto $photos): JsonResponse
    {
        $photo = $photos->prepare($request);
        $dish = $dishes->create($kitchens->for($this->owner($request)), $this->payload($request));

        if ($photo['present']) {
            $dish = $photos->apply($dish, $photo['bytes']);
        }

        return $this->resource($dish)->response()->setStatusCode(201);
    }

    public function update(UpdateDishRequest $request, string $publicId, ApprovedKitchen $kitchens, SaveDish $dishes, DishPhoto $photos): DishResource
    {
        $photo = $photos->prepare($request);
        $kitchen = $kitchens->for($this->owner($request));
        $dish = $dishes->update($this->dish($kitchen, $publicId), $request->safe()->only([
            'name_ar',
            'description_ar',
            'price',
            'prep_minutes',
            'availability',
            'preorder_lead_hours',
            'category_id',
            'is_active',
        ]));

        if ($photo['present']) {
            $dish = $photos->apply($dish, $photo['bytes']);
        }

        return $this->resource($dish);
    }

    public function destroy(Request $request, string $publicId, ApprovedKitchen $kitchens): Response
    {
        $this->dish($kitchens->for($this->owner($request)), $publicId)->delete();

        return response()->noContent();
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
     * @return array{name_ar: string, description_ar: ?string, price: mixed, category_id?: ?string, prep_minutes?: ?int, availability?: string, preorder_lead_hours?: ?int, is_active?: bool}
     */
    private function payload(StoreDishRequest $request): array
    {
        $payload = $request->safe()->only([
            'name_ar',
            'description_ar',
            'price',
            'prep_minutes',
            'availability',
            'preorder_lead_hours',
            'category_id',
            'is_active',
        ]);
        $payload['description_ar'] ??= null;

        return $payload;
    }

    private function dish(Kitchen $kitchen, string $publicId): Dish
    {
        $dish = Dish::query()
            ->where('kitchen_id', $kitchen->id)
            ->where('public_id', $publicId)
            ->first();

        if ($dish === null) {
            throw new ApiException(404, 'dish_not_found', 'الطبق غير موجود.');
        }

        return $dish;
    }

    /**
     * @return Collection<int, Dish>
     */
    private function dishes(Kitchen $kitchen, bool $activeOnly = false, bool $readyNow = false): Collection
    {
        return Dish::query()
            ->where('kitchen_id', $kitchen->id)
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->when($readyNow, fn ($query) => $query->whereIn('availability', AvailabilityMode::readyNowValues()))
            ->with('category')
            ->orderBy('id')
            ->get();
    }

    private function readyNowFilter(Request $request): bool
    {
        $filters = $request->validate([
            'ready_now' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
        ]);

        return is_string($filters['ready_now'] ?? null)
            && in_array($filters['ready_now'], ['1', 'true'], true);
    }

    private function resource(Dish $dish): DishResource
    {
        $dish->load('category');

        return new DishResource($dish);
    }
}
