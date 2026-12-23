<?php

namespace App\Jobs;

use App\Models\Device;
use App\Models\Notification;
use App\Push\FirebaseCloudMessaging;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $notificationId) {}

    public function handle(FirebaseCloudMessaging $messaging): void
    {
        $notification = Notification::query()->with('user.devices')->find($this->notificationId);

        if ($notification === null || $notification->user === null) {
            return;
        }

        $data = [
            'type' => $notification->type->value,
            'notification_id' => $notification->public_id,
        ];

        foreach ($notification->data ?? [] as $key => $value) {
            if (is_string($key) && (is_string($value) || is_numeric($value))) {
                $data[$key] = (string) $value;
            }
        }

        foreach ($notification->user->devices as $device) {
            if (! $device instanceof Device) {
                continue;
            }

            try {
                $messaging->send($device, $notification->title_ar, $notification->body_ar, $data);
            } catch (Throwable $exception) {
                Log::warning('FCM send failed.', [
                    'notification_id' => $notification->id,
                    'device_id' => $device->id,
                ]);
            }
        }
    }
}
