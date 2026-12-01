<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncKitchenCuisinesRequest;
use App\Http\Resources\KitchenResource;
use App\Menu\ApprovedKitchen;
use App\Menu\SyncKitchenCuisines;
use App\Models\User;

class KitchenCuisineController extends Controller
{
    public function update(SyncKitchenCuisinesRequest $request, ApprovedKitchen $kitchens, SyncKitchenCuisines $cuisines): KitchenResource
    {
        $kitchen = $cuisines->sync(
            $kitchens->for($this->owner($request)),
            $request->validated('cuisine_ids'),
        );

        $kitchen->load(['city', 'latestVerification', 'cuisines']);

        return new KitchenResource($kitchen);
    }

    private function owner(SyncKitchenCuisinesRequest $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }
}
