<?php

namespace App\Wallets;

use App\Enums\TopupStatus;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Events\WalletTopupConfirmed;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\User;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class CreditWallet
{
    /**
     * @param  array{amount: int, method: string, reference?: ?string}  $attributes
     */
    public function credit(User $admin, Kitchen $kitchen, array $attributes): WalletTopup
    {
        try {
            return DB::transaction(function () use ($admin, $kitchen, $attributes): WalletTopup {
                $wallet = KitchenWallet::query()
                    ->where('kitchen_id', $kitchen->id)
                    ->lockForUpdate()
                    ->first();

                if ($wallet === null) {
                    throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
                }

                $topup = WalletTopup::query()->create([
                    'kitchen_id' => $kitchen->id,
                    'amount' => $attributes['amount'],
                    'method' => $attributes['method'],
                    'reference' => $attributes['reference'] ?? null,
                    'status' => TopupStatus::Confirmed,
                    'confirmed_by' => $admin->id,
                    'confirmed_at' => now(),
                ]);

                WalletTransaction::query()->create([
                    'kitchen_id' => $kitchen->id,
                    'topup_id' => $topup->id,
                    'kind' => WalletTxKind::Topup,
                    'direction' => WalletTxDirection::Credit,
                    'amount' => $attributes['amount'],
                    'created_by' => $admin->id,
                ]);

                WalletTopupConfirmed::dispatch($topup);

                return $topup;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505' && str_contains($exception->getMessage(), 'wallet_topups_open_reference_unique')) {
                throw new ApiException(409, 'topup_reference_taken', 'مرجع التعبئة مستخدم.');
            }

            throw $exception;
        }
    }
}
