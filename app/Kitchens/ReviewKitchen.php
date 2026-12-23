<?php

namespace App\Kitchens;

use App\Auth\GrantRole;
use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Enums\VerificationResult;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Events\KitchenApproved;
use App\Events\KitchenRejected;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Kitchen;
use App\Models\KitchenVerification;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class ReviewKitchen
{
    public function __construct(private GrantRole $roles) {}

    public function approve(User $admin, Kitchen $kitchen): Kitchen
    {
        return DB::transaction(function () use ($admin, $kitchen): Kitchen {
            $locked = $this->lock($kitchen);

            if ($locked->status === KitchenStatus::Approved) {
                return $locked;
            }

            if ($locked->status !== KitchenStatus::Pending) {
                throw new ApiException(409, 'kitchen_not_pending', 'لا يمكن مراجعة المطبخ في هذه الحالة.');
            }

            $locked->status = KitchenStatus::Approved;
            $locked->save();

            $this->roles->grant($admin, $locked->owner, AppRole::Cook);
            $this->creditSignupBonus($locked, $admin);
            $this->verification($locked, $admin, VerificationResult::Passed, null);
            $this->audit($admin, $locked, 'kitchen.approved', null);
            KitchenApproved::dispatch($locked);

            return $locked;
        });
    }

    public function reject(User $admin, Kitchen $kitchen, ?string $notes): Kitchen
    {
        return DB::transaction(function () use ($admin, $kitchen, $notes): Kitchen {
            $locked = $this->lock($kitchen);

            if ($locked->status === KitchenStatus::Rejected) {
                return $locked;
            }

            if ($locked->status !== KitchenStatus::Pending) {
                throw new ApiException(409, 'kitchen_not_pending', 'لا يمكن مراجعة المطبخ في هذه الحالة.');
            }

            $locked->status = KitchenStatus::Rejected;
            $locked->save();

            $this->verification($locked, $admin, VerificationResult::Failed, $notes);
            $this->audit($admin, $locked, 'kitchen.rejected', $notes);
            KitchenRejected::dispatch($locked);

            return $locked;
        });
    }

    private function lock(Kitchen $kitchen): Kitchen
    {
        $locked = Kitchen::query()->with('owner')->whereKey($kitchen->id)->lockForUpdate()->first();

        if ($locked === null || $locked->owner === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $locked;
    }

    private function creditSignupBonus(Kitchen $kitchen, User $admin): void
    {
        $amount = $this->signupBonus();

        if (bccomp($amount, '0', 2) !== 1) {
            return;
        }

        $alreadyCredited = WalletTransaction::query()
            ->where('kitchen_id', $kitchen->id)
            ->where('kind', WalletTxKind::SignupBonus->value)
            ->exists();

        if ($alreadyCredited) {
            return;
        }

        WalletTransaction::query()->create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::SignupBonus,
            'direction' => WalletTxDirection::Credit,
            'amount' => $amount,
            'created_by' => $admin->id,
        ]);
    }

    private function signupBonus(): string
    {
        $value = DB::table('app_settings')->where('key', 'default_signup_bonus')->value('value');

        if (! is_string($value) || ! preg_match('/^\d+(\.\d+)?$/', $value)) {
            return '0.00';
        }

        return bcadd($value, '0', 2);
    }

    private function verification(Kitchen $kitchen, User $admin, VerificationResult $result, ?string $notes): void
    {
        KitchenVerification::query()->create([
            'kitchen_id' => $kitchen->id,
            'step' => 'application',
            'result' => $result,
            'notes' => $notes,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);
    }

    private function audit(User $admin, Kitchen $kitchen, string $action, ?string $notes): void
    {
        AuditLog::query()->create([
            'actor_id' => $admin->id,
            'action' => $action,
            'target_type' => 'kitchens',
            'target_id' => $kitchen->id,
            'new_values' => $notes === null ? ['status' => $kitchen->status->value] : [
                'status' => $kitchen->status->value,
                'notes' => $notes,
            ],
        ]);
    }
}
