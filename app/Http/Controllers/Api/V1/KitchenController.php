<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\KitchenApplicationRequest;
use App\Http\Resources\KitchenResource;
use App\Kitchens\SubmitKitchen;
use App\Models\Kitchen;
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
