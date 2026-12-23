<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = Notification::query()
            ->where('user_id', $this->user($request)->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => NotificationResource::collection($notifications)->resolve(),
        ]);
    }

    public function read(Request $request, string $publicId): NotificationResource
    {
        $notification = Notification::query()
            ->where('user_id', $this->user($request)->id)
            ->where('public_id', $publicId)
            ->first();

        if ($notification === null) {
            throw new ApiException(404, 'notification_not_found', 'الإشعار غير موجود.');
        }

        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }

        return new NotificationResource($notification);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }
}
