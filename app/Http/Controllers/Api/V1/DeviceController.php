<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDeviceRequest;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\Response;

class DeviceController extends Controller
{
    public function store(StoreDeviceRequest $request): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        Device::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'fcm_token' => $request->validated('fcm_token'),
            ],
            [
                'platform' => $request->validated('platform'),
                'last_seen_at' => now(),
            ],
        );

        return response()->noContent();
    }
}
