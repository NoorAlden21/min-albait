<?php

namespace App\Orders;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ListAdminOrders
{
    /**
     * @return Builder<Order>
     */
    public function query(Request $request, ?Kitchen $kitchen = null): Builder
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(OrderStatus::class)],
            'order_type' => ['sometimes', Rule::enum(OrderType::class)],
            'delivery_status' => ['sometimes', Rule::enum(DeliveryStatus::class)],
            'delivery_mode' => ['sometimes', Rule::in(['kitchen', 'platform'])],
            'kitchen_id' => ['sometimes', 'uuid'],
            'customer_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'q' => ['sometimes', 'string', 'max:40'],
        ]);

        $orders = Order::query()
            ->with(['items.dish', 'kitchen', 'delivery.driver.user', 'customer'])
            ->orderByDesc('id');

        if ($kitchen !== null) {
            $orders->where('kitchen_id', $kitchen->id);
        } elseif (is_string($filters['kitchen_id'] ?? null)) {
            $orders->where('kitchen_id', $this->kitchen($filters['kitchen_id'])->id);
        }

        if (is_string($filters['customer_id'] ?? null)) {
            $orders->where('customer_id', $this->customer($filters['customer_id'])->id);
        }

        if (is_string($filters['status'] ?? null)) {
            $orders->where('status', $filters['status']);
        }

        if (is_string($filters['order_type'] ?? null)) {
            $orders->where('order_type', $filters['order_type']);
        }

        if (is_string($filters['delivery_mode'] ?? null)) {
            $orders->where('delivery_mode', $filters['delivery_mode']);
        }

        if (is_string($filters['delivery_status'] ?? null)) {
            $orders->whereHas('delivery', fn (Builder $query) => $query->where('status', $filters['delivery_status']));
        }

        if (is_string($filters['from'] ?? null)) {
            $orders->where('placed_at', '>=', $this->bound($filters['from'], start: true));
        }

        if (is_string($filters['to'] ?? null)) {
            $orders->where('placed_at', '<=', $this->bound($filters['to'], start: false));
        }

        if (is_string($filters['q'] ?? null) && $filters['q'] !== '') {
            $orders->where('order_number', 'ilike', '%'.$filters['q'].'%');
        }

        return $orders;
    }

    private function bound(string $value, bool $start): Carbon
    {
        $time = Carbon::parse($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $start ? $time->startOfDay() : $time->endOfDay();
        }

        return $time;
    }

    private function kitchen(string $publicId): Kitchen
    {
        $kitchen = Kitchen::query()->where('public_id', $publicId)->first();

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $kitchen;
    }

    private function customer(string $publicId): User
    {
        $user = User::query()->where('public_id', $publicId)->first();

        if ($user === null) {
            throw new ApiException(404, 'user_not_found', 'المستخدم غير موجود.');
        }

        return $user;
    }
}
