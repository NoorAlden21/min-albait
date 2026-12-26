<?php

namespace App\Orders;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PromoFunder;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DriverOrder
{
    /**
     * @return Collection<int, Order>
     */
    public function available(User $user): Collection
    {
        $driver = $this->profile($user);

        if (! $driver->is_online) {
            return new Collection;
        }

        return Order::query()
            ->where('status', OrderStatus::ReadyForPickup)
            ->where('customer_id', '!=', $user->id)
            ->where('kitchen_payable', '<=', $driver->max_order_cash)
            ->whereHas('delivery', function ($query): void {
                $query->whereNull('driver_id')->where('status', DeliveryStatus::Unassigned);
            })
            ->whereHas('kitchen', function ($query) use ($driver, $user): void {
                $query->where('city_id', $driver->city_id)->where('owner_id', '!=', $user->id);
            })
            ->with(['items', 'kitchen', 'delivery', 'customer'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Order>
     */
    public function active(User $user): Collection
    {
        $this->profile($user);

        return Order::query()
            ->whereIn('status', [OrderStatus::ReadyForPickup, OrderStatus::PickedUp])
            ->whereHas('delivery', function ($query) use ($user): void {
                $query->where('driver_id', $user->id);
            })
            ->with(['items', 'kitchen', 'delivery', 'customer'])
            ->orderByDesc('id')
            ->get();
    }

    public function claim(User $user, string $publicId): Order
    {
        $driver = $this->profile($user);
        $order = $this->find($publicId);

        try {
            return DB::transaction(function () use ($user, $driver, $order): Order {
                $locked = $this->lockOrder($order);
                $delivery = $this->lockDelivery($locked);

                if ($delivery->driver_id !== null && (int) $delivery->driver_id === $user->id) {
                    return $locked;
                }

                if ($delivery->driver_id !== null) {
                    throw new ApiException(409, 'delivery_taken', 'الطلب محجوز لسائق آخر.');
                }

                $kitchen = $this->kitchen($locked);
                $this->assertCanCarry($user, $driver, $locked, $kitchen);

                if ($locked->status !== OrderStatus::ReadyForPickup || $delivery->status !== DeliveryStatus::Unassigned) {
                    throw new ApiException(409, 'order_not_ready', 'الطلب غير جاهز للاستلام.');
                }

                $delivery->driver_id = $user->id;
                $delivery->status = DeliveryStatus::Assigned;
                $delivery->assigned_at = now();
                $delivery->save();

                return $locked;
            });
        } catch (QueryException $exception) {
            $this->rethrowSelfDelivery($exception);
        }
    }

    public function pickup(User $user, string $publicId): Order
    {
        $this->profile($user);
        $order = $this->find($publicId);

        return DB::transaction(function () use ($user, $order): Order {
            $locked = $this->lockOrder($order);
            $delivery = $this->lockDelivery($locked);
            $this->assertMine($delivery, $user);

            if ($locked->status === OrderStatus::PickedUp) {
                return $locked;
            }

            if ($locked->status !== OrderStatus::ReadyForPickup || $delivery->status !== DeliveryStatus::Assigned) {
                throw new ApiException(409, 'order_status_invalid', 'لا يمكن تغيير حالة الطلب.');
            }

            $paidAt = now();
            $delivery->status = DeliveryStatus::PickedUp;
            $delivery->picked_up_at = $paidAt;
            $delivery->kitchen_paid_at = $paidAt;
            $delivery->kitchen_paid_amount = $locked->kitchen_payable;
            $delivery->save();

            $locked->status = OrderStatus::PickedUp;
            $locked->save();
            $this->history($locked, $user);

            return $locked;
        });
    }

    public function deliver(User $user, string $publicId): Order
    {
        $this->profile($user);
        $order = $this->find($publicId);

        return DB::transaction(function () use ($user, $order): Order {
            $locked = $this->lockOrder($order);
            $delivery = $this->lockDelivery($locked);
            $this->assertMine($delivery, $user);

            if ($locked->status === OrderStatus::Delivered) {
                return $locked;
            }

            if ($locked->status !== OrderStatus::PickedUp || $delivery->status !== DeliveryStatus::PickedUp) {
                throw new ApiException(409, 'order_status_invalid', 'لا يمكن تغيير حالة الطلب.');
            }

            $this->lockWallet($locked);

            $deliveredAt = now();
            $delivery->status = DeliveryStatus::Delivered;
            $delivery->delivered_at = $deliveredAt;
            $delivery->cash_collected = $locked->total;
            $delivery->save();

            $locked->status = OrderStatus::Delivered;
            $locked->delivered_at = $deliveredAt;
            $locked->save();
            $this->settle($locked, $user);
            $this->history($locked, $user);

            return $locked;
        });
    }

    private function profile(User $user): Driver
    {
        $driver = $user->driver;

        if ($driver === null) {
            throw new ApiException(404, 'driver_not_found', 'ملف السائق غير موجود.');
        }

        return $driver;
    }

    private function find(string $publicId): Order
    {
        $order = Order::query()->where('public_id', $publicId)->first();

        if ($order === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return $order;
    }

    private function lockOrder(Order $order): Order
    {
        $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return $locked;
    }

    private function lockDelivery(Order $order): Delivery
    {
        $delivery = Delivery::query()->where('order_id', $order->id)->lockForUpdate()->first();

        if ($delivery === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return $delivery;
    }

    private function kitchen(Order $order): Kitchen
    {
        $kitchen = Kitchen::query()->find($order->kitchen_id);

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $kitchen;
    }

    private function assertCanCarry(User $user, Driver $driver, Order $order, Kitchen $kitchen): void
    {
        if ((int) $order->customer_id === $user->id || (int) $kitchen->owner_id === $user->id) {
            throw new ApiException(409, 'own_delivery', 'لا يمكنك توصيل هذا الطلب.');
        }

        if ((int) $kitchen->city_id !== (int) $driver->city_id) {
            throw new ApiException(409, 'driver_city', 'التوصيل خارج مدينتك.');
        }

        if (! $driver->is_online) {
            throw new ApiException(409, 'driver_offline', 'فعّل الاتصال قبل استلام الطلب.');
        }

        if (bccomp($this->money($driver->max_order_cash), $this->money($order->kitchen_payable), 2) === -1) {
            throw new ApiException(409, 'cash_limit', 'المبلغ المطلوب أعلى من حد النقد لديك.');
        }
    }

    private function assertMine(Delivery $delivery, User $user): void
    {
        if ((int) $delivery->driver_id !== $user->id) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }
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

    private function settle(Order $order, User $driver): void
    {
        if (bccomp($this->money($order->commission_amount), '0.00', 2) === 1) {
            WalletTransaction::query()->create([
                'kitchen_id' => $order->kitchen_id,
                'order_id' => $order->id,
                'kind' => WalletTxKind::Commission,
                'direction' => WalletTxDirection::Debit,
                'amount' => $order->commission_amount,
                'created_by' => $driver->id,
            ]);
        }

        if ($order->discount_funded_by === PromoFunder::Platform && bccomp($this->money($order->discount), '0.00', 2) === 1) {
            WalletTransaction::query()->create([
                'kitchen_id' => $order->kitchen_id,
                'order_id' => $order->id,
                'kind' => WalletTxKind::PromoCredit,
                'direction' => WalletTxDirection::Credit,
                'amount' => $order->discount,
                'created_by' => $driver->id,
            ]);
        }
    }

    private function history(Order $order, User $driver): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'status' => $order->status,
            'changed_by' => $driver->id,
        ]);
    }

    private function rethrowSelfDelivery(QueryException $exception): never
    {
        if (str_contains($exception->getMessage(), 'cannot deliver')) {
            throw new ApiException(409, 'own_delivery', 'لا يمكنك توصيل هذا الطلب.');
        }

        throw $exception;
    }

    private function money(mixed $value): string
    {
        if (! is_numeric($value)) {
            return '0.00';
        }

        return bcadd((string) $value, '0', 2);
    }
}
