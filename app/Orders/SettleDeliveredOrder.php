<?php

namespace App\Orders;

use App\Enums\PromoFunder;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;

class SettleDeliveredOrder
{
    public function settle(Order $order, User $actor): void
    {
        if (bccomp($this->money($order->commission_amount), '0.00', 2) === 1) {
            WalletTransaction::query()->create([
                'kitchen_id' => $order->kitchen_id,
                'order_id' => $order->id,
                'kind' => WalletTxKind::Commission,
                'direction' => WalletTxDirection::Debit,
                'amount' => $order->commission_amount,
                'created_by' => $actor->id,
            ]);
        }

        if ($order->discount_funded_by === PromoFunder::Platform && bccomp($this->money($order->discount), '0.00', 2) === 1) {
            WalletTransaction::query()->create([
                'kitchen_id' => $order->kitchen_id,
                'order_id' => $order->id,
                'kind' => WalletTxKind::PromoCredit,
                'direction' => WalletTxDirection::Credit,
                'amount' => $order->discount,
                'created_by' => $actor->id,
            ]);
        }
    }

    private function money(mixed $value): string
    {
        if (! is_numeric($value)) {
            return '0.00';
        }

        return bcadd((string) $value, '0', 2);
    }
}
