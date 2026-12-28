<?php

namespace App\Orders;

use App\Enums\DeliveryMode;
use App\Enums\DeliveryStatus;
use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Events\OrderAccepted;
use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderPickedUp;
use App\Events\OrderReadyForPickup;
use App\Events\OrderRejected;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CookOrder
{
    public function __construct(private SettleDeliveredOrder $settlements) {}

    public function accept(User $cook, string $publicId, ?int $prepMinutes = null): Order
    {
        $kitchen = $this->kitchen($cook);
        $order = $this->order($kitchen, $publicId);

        return DB::transaction(function () use ($cook, $order, $prepMinutes): Order {
            $locked = $this->lock($order);

            if ($locked->status === OrderStatus::Accepted) {
                return $locked;
            }

            if ($locked->status !== OrderStatus::Placed) {
                throw new ApiException(409, 'order_not_placed', 'لا يمكن قبول الطلب في هذه الحالة.');
            }

            $wallet = $this->lockWallet($locked);
            $kitchen = $this->freshKitchen($locked);

            if ($kitchen->status !== KitchenStatus::Approved) {
                throw new ApiException(409, 'kitchen_not_approved', 'لا يمكن قبول الطلب قبل اعتماد المطبخ.');
            }

            if ($locked->order_type !== OrderType::Scheduled && ! $kitchen->is_open_now) {
                throw new ApiException(409, 'kitchen_closed', 'المطبخ مغلق.');
            }

            $this->assertScheduled($kitchen, $locked);
            $this->assertCapacity($kitchen);
            $this->assertWallet($kitchen, $wallet, $locked);

            $locked->status = OrderStatus::Accepted;
            $locked->delivery_mode = $kitchen->delivery_mode ?? DeliveryMode::Kitchen;
            $locked->estimated_ready_at = $prepMinutes === null ? null : now()->addMinutes($prepMinutes);
            $locked->save();
            $this->history($locked, $cook, null);
            OrderAccepted::dispatch($locked);

            return $locked;
        });
    }

    public function cancel(User $customer, string $publicId, ?string $reason): Order
    {
        $order = Order::query()
            ->where('customer_id', $customer->id)
            ->where('public_id', $publicId)
            ->first();

        if ($order === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return DB::transaction(function () use ($customer, $order, $reason): Order {
            $locked = $this->lock($order);

            if ($locked->status === OrderStatus::Cancelled) {
                return $locked;
            }

            if ($locked->status !== OrderStatus::Placed) {
                throw new ApiException(409, 'order_not_placed', 'لا يمكن إلغاء الطلب في هذه الحالة.');
            }

            $locked->status = OrderStatus::Cancelled;
            $locked->cancelled_at = now();
            $locked->cancelled_by = $customer->id;
            $locked->save();
            $this->releasePromotion($locked);
            $this->history($locked, $customer, $reason);
            OrderCancelled::dispatch($locked);

            return $locked;
        });
    }

    public function reject(User $cook, string $publicId, ?string $reason): Order
    {
        $kitchen = $this->kitchen($cook);
        $order = $this->order($kitchen, $publicId);

        return DB::transaction(function () use ($cook, $order, $reason): Order {
            $locked = $this->lock($order);

            if ($locked->status === OrderStatus::Rejected) {
                return $locked;
            }

            if ($locked->status !== OrderStatus::Placed) {
                throw new ApiException(409, 'order_not_placed', 'لا يمكن رفض الطلب في هذه الحالة.');
            }

            $locked->status = OrderStatus::Rejected;
            $locked->save();
            $this->releasePromotion($locked);
            $this->history($locked, $cook, $reason);
            OrderRejected::dispatch($locked);

            return $locked;
        });
    }

    public function advance(User $cook, string $publicId, OrderStatus $status): Order
    {
        $kitchen = $this->kitchen($cook);
        $order = $this->order($kitchen, $publicId);

        return DB::transaction(function () use ($cook, $order, $status): Order {
            $locked = $this->lock($order);

            if ($locked->status === $status) {
                return $locked;
            }

            $kitchenDelivery = ($locked->delivery_mode ?? DeliveryMode::Kitchen) === DeliveryMode::Kitchen;

            $next = match ($locked->status) {
                OrderStatus::Accepted => OrderStatus::Preparing,
                OrderStatus::Preparing => OrderStatus::ReadyForPickup,
                OrderStatus::ReadyForPickup => $kitchenDelivery ? OrderStatus::PickedUp : null,
                OrderStatus::PickedUp => $kitchenDelivery ? OrderStatus::Delivered : null,
                default => null,
            };

            if ($next !== $status) {
                throw new ApiException(409, 'order_status_invalid', 'لا يمكن تغيير حالة الطلب.');
            }

            if ($status === OrderStatus::PickedUp) {
                $this->markPickedUp($locked);
            }

            if ($status === OrderStatus::Delivered) {
                $this->markDelivered($locked, $cook);
            }

            $locked->status = $status;
            $locked->save();
            $this->history($locked, $cook, null);

            if ($status === OrderStatus::ReadyForPickup) {
                OrderReadyForPickup::dispatch($locked);
            }

            if ($status === OrderStatus::PickedUp) {
                OrderPickedUp::dispatch($locked);
            }

            if ($status === OrderStatus::Delivered) {
                OrderDelivered::dispatch($locked);
            }

            return $locked;
        });
    }

    private function markPickedUp(Order $order): void
    {
        $delivery = Delivery::query()->where('order_id', $order->id)->lockForUpdate()->first();

        if ($delivery === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        $paidAt = now();
        $delivery->status = DeliveryStatus::PickedUp;
        $delivery->picked_up_at = $paidAt;
        $delivery->kitchen_paid_at = $paidAt;
        $delivery->kitchen_paid_amount = $order->kitchen_payable;
        $delivery->save();
    }

    private function markDelivered(Order $order, User $cook): void
    {
        $delivery = Delivery::query()->where('order_id', $order->id)->lockForUpdate()->first();

        if ($delivery === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        $this->lockWallet($order);

        $deliveredAt = now();
        $delivery->status = DeliveryStatus::Delivered;
        $delivery->delivered_at = $deliveredAt;
        $delivery->cash_collected = $order->total;
        $delivery->save();

        $order->delivered_at = $deliveredAt;
        $this->settlements->settle($order, $cook);
    }

    private function kitchen(User $cook): Kitchen
    {
        $kitchen = $cook->kitchen;

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $kitchen;
    }

    private function order(Kitchen $kitchen, string $publicId): Order
    {
        $order = Order::query()
            ->where('kitchen_id', $kitchen->id)
            ->where('public_id', $publicId)
            ->first();

        if ($order === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return $order;
    }

    private function lock(Order $order): Order
    {
        $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return $locked;
    }

    private function lockWallet(Order $order): KitchenWallet
    {
        $wallet = KitchenWallet::query()
            ->where('kitchen_id', $order->kitchen_id)
            ->lockForUpdate()
            ->first();

        if ($wallet === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $wallet;
    }

    private function freshKitchen(Order $order): Kitchen
    {
        $kitchen = Kitchen::query()->find($order->kitchen_id);

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $kitchen;
    }

    private function assertScheduled(Kitchen $kitchen, Order $order): void
    {
        if ($order->order_type !== OrderType::Scheduled) {
            return;
        }

        if (! $kitchen->accepts_preorders) {
            throw new ApiException(409, 'preorders_closed', 'المطبخ لا يقبل الطلبات المجدولة.');
        }
    }

    private function assertCapacity(Kitchen $kitchen): void
    {
        $todayEnd = now()->timezone('Asia/Damascus')->startOfDay()->addDay()->utc();
        $cooking = array_map(
            fn (OrderStatus $status): string => $status->value,
            OrderStatus::cooking(),
        );

        $active = Order::query()
            ->where('kitchen_id', $kitchen->id)
            ->where(function ($query) use ($cooking, $todayEnd): void {
                $query->where(function ($readyNow) use ($cooking): void {
                    $readyNow->where('order_type', OrderType::ReadyNow->value)
                        ->whereIn('status', $cooking);
                })->orWhere(function ($scheduled) use ($todayEnd): void {
                    $scheduled->where('order_type', OrderType::Scheduled->value)
                        ->where(function ($inner) use ($todayEnd): void {
                            $inner->where('status', OrderStatus::Preparing->value)
                                ->orWhere(function ($accepted) use ($todayEnd): void {
                                    $accepted->where('status', OrderStatus::Accepted->value)
                                        ->where('scheduled_for', '<', $todayEnd);
                                });
                        });
                });
            })
            ->count();

        if ($active >= $kitchen->max_active_orders) {
            throw new ApiException(409, 'kitchen_busy', 'المطبخ وصل إلى حد الطلبات النشطة.');
        }
    }

    private function assertWallet(Kitchen $kitchen, KitchenWallet $wallet, Order $order): void
    {
        $reserved = Order::query()
            ->where('kitchen_id', $kitchen->id)
            ->whereIn('status', $this->activeStatuses())
            ->sum('commission_amount');
        $remaining = bcsub(
            bcsub($this->money($wallet->balance), $this->money($reserved), 2),
            $this->money($order->commission_amount),
            2,
        );

        if (bccomp($remaining, $this->money($kitchen->min_wallet_balance), 2) === -1) {
            throw new ApiException(409, 'wallet_short', 'رصيد المحفظة لا يكفي لقبول الطلب.');
        }
    }

    /**
     * @return list<string>
     */
    private function activeStatuses(): array
    {
        return array_map(
            fn (OrderStatus $status): string => $status->value,
            OrderStatus::reservingCommission(),
        );
    }

    private function releasePromotion(Order $order): void
    {
        $redemption = PromotionRedemption::query()
            ->where('order_id', $order->id)
            ->lockForUpdate()
            ->first();

        if ($redemption === null || $redemption->reversed_at !== null) {
            return;
        }

        $redemption->reversed_at = now();
        $redemption->save();

        $promotion = Promotion::query()
            ->whereKey($redemption->promotion_id)
            ->lockForUpdate()
            ->first();

        if ($promotion !== null && $promotion->used_count > 0) {
            $promotion->decrement('used_count');
        }
    }

    private function history(Order $order, User $cook, ?string $reason): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'status' => $order->status,
            'changed_by' => $cook->id,
            'reason' => $reason,
        ]);
    }

    private function money(mixed $value): string
    {
        if (! is_numeric($value)) {
            return '0.00';
        }

        return bcadd((string) $value, '0', 2);
    }
}
