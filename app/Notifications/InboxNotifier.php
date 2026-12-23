<?php

namespace App\Notifications;

use App\Enums\AppRole;
use App\Enums\NotificationType;
use App\Jobs\SendPushNotification;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserRole;

class InboxNotifier
{
    /**
     * @param  array<string, string>  $data
     */
    public function send(User $user, NotificationType $type, string $title, string $body, array $data): void
    {
        $notification = Notification::query()->create([
            'user_id' => $user->id,
            'type' => $type,
            'title_ar' => $title,
            'body_ar' => $body,
            'data' => $data,
        ]);

        SendPushNotification::dispatch($notification->id);
    }

    /**
     * @param  array<string, string>  $data
     */
    public function sendToAdmins(NotificationType $type, string $title, string $body, array $data): void
    {
        $adminIds = UserRole::query()
            ->where('role', AppRole::Admin->value)
            ->pluck('user_id');

        User::query()
            ->whereIn('id', $adminIds)
            ->where('is_active', true)
            ->each(function (User $admin) use ($type, $title, $body, $data): void {
                $this->send($admin, $type, $title, $body, $data);
            });
    }
}
