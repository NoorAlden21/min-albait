<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\KitchenApplicationRequest;
use App\Http\Requests\Api\V1\SetKitchenOpenRequest;
use App\Http\Resources\KitchenResource;
use App\Kitchens\SetKitchenOpen;
use App\Kitchens\SubmitKitchen;
use App\Menu\ApprovedKitchen;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KitchenController extends Controller
{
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

    public function open(SetKitchenOpenRequest $request, ApprovedKitchen $kitchens, SetKitchenOpen $open): KitchenResource
    {
        $kitchen = $open->set(
            $kitchens->for($this->owner($request), 'لا يمكن فتح المطبخ قبل اعتماده.'),
            $request->boolean('is_open_now'),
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
        ]);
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

    private function resource(Kitchen $kitchen): KitchenResource
    {
        $kitchen->load(['city', 'latestVerification', 'cuisines']);

        return new KitchenResource($kitchen);
    }
}
