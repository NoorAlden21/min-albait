<?php

namespace App\Auth;

use App\Enums\DeliveryStatus;
use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CloseAccount
{
    public function __invoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($this->isBusy($locked)) {
                throw new ApiException(409, 'account_busy', 'لا يمكن إغلاق الحساب أثناء طلب أو توصيل أو مطبخ نشط.');
            }

            $locked->forceFill(['is_active' => false])->save();
            $locked->tokens()->delete();
            $locked->devices()->delete();

            AuditLog::query()->create([
                'actor_id' => $locked->id,
                'action' => 'account.deleted',
                'target_type' => 'users',
                'target_id' => $locked->id,
            ]);

            $locked->delete();
        });
    }

    private function isBusy(User $user): bool
    {
        $openOrder = $user->orders()
            ->whereNotIn('status', [
                OrderStatus::Delivered,
                OrderStatus::Cancelled,
                OrderStatus::Rejected,
                OrderStatus::Failed,
            ])
            ->exists();

        if ($openOrder) {
            return true;
        }

        $openDelivery = Delivery::query()
            ->where('driver_id', $user->id)
            ->whereNotIn('status', [
                DeliveryStatus::Delivered,
                DeliveryStatus::Failed,
            ])
            ->exists();

        if ($openDelivery) {
            return true;
        }

        return $user->kitchen()
            ->whereIn('status', [KitchenStatus::Pending, KitchenStatus::Approved])
            ->exists();
    }
}
