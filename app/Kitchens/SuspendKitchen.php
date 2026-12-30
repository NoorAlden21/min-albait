<?php

namespace App\Kitchens;

use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Kitchen;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SuspendKitchen
{
    public function suspend(User $admin, Kitchen $kitchen): Kitchen
    {
        return DB::transaction(function () use ($admin, $kitchen): Kitchen {
            $locked = $this->lock($kitchen);

            if ($locked->status === KitchenStatus::Suspended) {
                return $locked;
            }

            if ($locked->status !== KitchenStatus::Approved) {
                throw new ApiException(409, 'kitchen_not_approved', 'لا يمكن إيقاف المطبخ في هذه الحالة.');
            }

            $locked->status = KitchenStatus::Suspended;
            $locked->is_open_now = false;
            $locked->save();
            $this->audit($admin, $locked, 'kitchen.suspended');

            return $locked;
        });
    }

    public function unsuspend(User $admin, Kitchen $kitchen): Kitchen
    {
        return DB::transaction(function () use ($admin, $kitchen): Kitchen {
            $locked = $this->lock($kitchen);

            if ($locked->status === KitchenStatus::Approved) {
                return $locked;
            }

            if ($locked->status !== KitchenStatus::Suspended) {
                throw new ApiException(409, 'kitchen_not_suspended', 'المطبخ ليس موقوفاً.');
            }

            $locked->status = KitchenStatus::Approved;
            $locked->save();
            $this->audit($admin, $locked, 'kitchen.unsuspended');

            return $locked;
        });
    }

    private function lock(Kitchen $kitchen): Kitchen
    {
        $locked = Kitchen::query()->whereKey($kitchen->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $locked;
    }

    private function audit(User $admin, Kitchen $kitchen, string $action): void
    {
        AuditLog::query()->create([
            'actor_id' => $admin->id,
            'action' => $action,
            'target_type' => 'kitchens',
            'target_id' => $kitchen->id,
            'new_values' => ['status' => $kitchen->status->value],
        ]);
    }
}
