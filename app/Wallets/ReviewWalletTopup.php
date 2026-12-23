<?php

namespace App\Wallets;

use App\Enums\TopupStatus;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Events\WalletTopupConfirmed;
use App\Events\WalletTopupRejected;
use App\Exceptions\ApiException;
use App\Models\KitchenWallet;
use App\Models\User;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ReviewWalletTopup
{
    public function confirm(User $admin, WalletTopup $topup, int $amount): WalletTopup
    {
        try {
            return DB::transaction(function () use ($admin, $topup, $amount): WalletTopup {
                $this->lockWallet($topup);
                $locked = $this->lock($topup);

                if ($locked->status === TopupStatus::Confirmed) {
                    return $locked->load(['wallet', 'paymentMethod', 'kitchen']);
                }

                if ($locked->status !== TopupStatus::Pending) {
                    throw new ApiException(409, 'topup_not_pending', 'لا يمكن مراجعة طلب التعبئة في هذه الحالة.');
                }

                $locked->amount = $amount;
                $locked->status = TopupStatus::Confirmed;
                $locked->confirmed_by = $admin->id;
                $locked->confirmed_at = now();
                $locked->save();

                WalletTransaction::query()->create([
                    'kitchen_id' => $locked->kitchen_id,
                    'topup_id' => $locked->id,
                    'kind' => WalletTxKind::Topup,
                    'direction' => WalletTxDirection::Credit,
                    'amount' => $amount,
                    'created_by' => $admin->id,
                ]);

                $confirmed = $locked->load(['wallet', 'paymentMethod', 'kitchen']);
                WalletTopupConfirmed::dispatch($confirmed);

                return $confirmed;
            });
        } catch (QueryException $exception) {
            $this->rethrowTakenReference($exception);
        }
    }

    public function reject(WalletTopup $topup, string $reason): WalletTopup
    {
        return DB::transaction(function () use ($topup, $reason): WalletTopup {
            $locked = $this->lock($topup);

            if ($locked->status === TopupStatus::Rejected) {
                return $locked->load(['wallet', 'paymentMethod', 'kitchen']);
            }

            if ($locked->status !== TopupStatus::Pending) {
                throw new ApiException(409, 'topup_not_pending', 'لا يمكن مراجعة طلب التعبئة في هذه الحالة.');
            }

            $locked->status = TopupStatus::Rejected;
            $locked->rejection_reason = $reason;
            $locked->save();

            $rejected = $locked->load(['wallet', 'paymentMethod', 'kitchen']);
            WalletTopupRejected::dispatch($rejected);

            return $rejected;
        });
    }

    private function lock(WalletTopup $topup): WalletTopup
    {
        $locked = WalletTopup::query()->whereKey($topup->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw new ApiException(404, 'topup_not_found', 'طلب التعبئة غير موجود.');
        }

        return $locked;
    }

    private function lockWallet(WalletTopup $topup): void
    {
        $wallet = KitchenWallet::query()
            ->where('kitchen_id', $topup->kitchen_id)
            ->lockForUpdate()
            ->first();

        if ($wallet === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }
    }

    private function rethrowTakenReference(QueryException $exception): never
    {
        if (($exception->errorInfo[0] ?? null) === '23505' && str_contains($exception->getMessage(), 'wallet_topups_open_reference_unique')) {
            throw new ApiException(409, 'topup_reference_taken', 'مرجع التعبئة مستخدم.');
        }

        throw $exception;
    }
}
