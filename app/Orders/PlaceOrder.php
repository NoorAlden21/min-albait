<?php

namespace App\Orders;

use App\Enums\AvailabilityMode;
use App\Enums\DeliveryStatus;
use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Events\OrderPlaced;
use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\Delivery;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PlaceOrder
{
    public function __construct(private QuoteDelivery $quotes) {}

    /**
     * @param  array{client_request_id: string, kitchen_id: string, address_id?: ?string, customer_notes?: ?string, scheduled_for?: ?string, items: list<array{dish_id: string, quantity: int, notes?: ?string}>}  $attributes
     * @return array{order: Order, created: bool}
     */
    public function place(User $customer, array $attributes): array
    {
        try {
            return DB::transaction(function () use ($customer, $attributes): array {
                $existing = Order::query()
                    ->where('client_request_id', $attributes['client_request_id'])
                    ->first();

                if ($existing !== null) {
                    if ($existing->customer_id !== $customer->id) {
                        throw new ApiException(409, 'client_request_taken', 'رقم الطلب مستخدم.');
                    }

                    return ['order' => $existing, 'created' => false];
                }

                $this->assertCanOrder($customer);

                $kitchen = Kitchen::query()
                    ->where('public_id', $attributes['kitchen_id'])
                    ->lockForUpdate()
                    ->first();

                if ($kitchen === null || $kitchen->status !== KitchenStatus::Approved) {
                    throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
                }

                if ($kitchen->owner_id === $customer->id) {
                    throw new ApiException(409, 'own_kitchen', 'لا يمكنك الطلب من مطبخك.');
                }

                $address = $this->address($customer, $attributes['address_id'] ?? null);

                if ($address->city_id !== $kitchen->city_id) {
                    throw new ApiException(422, 'city_mismatch', 'العنوان خارج مدينة المطبخ.');
                }

                $quote = $this->quotes->quote($kitchen, $address);
                $meters = $quote['meters'];
                $fee = $quote['fee'];
                $lines = $this->lines($kitchen, $attributes['items']);
                $schedule = $this->schedule($kitchen, $lines, $attributes['scheduled_for'] ?? null);
                $subtotal = $this->subtotal($lines);
                $bps = $kitchen->commission_rate_bps ?? (int) $this->setting('default_commission_bps', '1800');
                $commission = $this->commission($subtotal, $bps);

                $order = Order::query()->create([
                    'client_request_id' => $attributes['client_request_id'],
                    'customer_id' => $customer->id,
                    'kitchen_id' => $kitchen->id,
                    'address_id' => $address->id,
                    'delivery_address_snapshot' => [
                        'street_text' => $address->street_text,
                        'building_notes' => $address->building_notes,
                        'label' => $address->label,
                        'latitude' => $address->latitude,
                        'longitude' => $address->longitude,
                        'city_name_ar' => $address->city->name_ar,
                        'distance_source' => 'straight_line',
                        'distance_multiplier' => $this->quotes->multiplier(),
                    ],
                    'order_type' => $schedule['order_type'],
                    'scheduled_for' => $schedule['scheduled_for'],
                    'status' => OrderStatus::Placed,
                    'payment_method' => PaymentMethod::Cod,
                    'subtotal' => $subtotal,
                    'discount' => '0.00',
                    'kitchen_payable' => $subtotal,
                    'delivery_fee' => $fee,
                    'total' => bcadd($subtotal, $fee, 2),
                    'road_distance_meters' => $meters,
                    'commission_base' => $subtotal,
                    'commission_bps' => $bps,
                    'commission_amount' => $commission,
                    'customer_notes' => $attributes['customer_notes'] ?? null,
                    'placed_at' => now(),
                ]);

                foreach ($lines as $line) {
                    OrderItem::query()->create([
                        'order_id' => $order->id,
                        'dish_id' => $line['dish_id'],
                        'dish_name_snapshot' => $line['name_ar'],
                        'unit_price' => $line['unit_price'],
                        'quantity' => $line['quantity'],
                        'line_total' => $line['line_total'],
                        'notes' => $line['notes'],
                        'image_path' => $line['image_path'],
                    ]);
                }

                OrderStatusHistory::query()->create([
                    'order_id' => $order->id,
                    'status' => OrderStatus::Placed,
                    'changed_by' => $customer->id,
                ]);

                Delivery::query()->create([
                    'order_id' => $order->id,
                    'status' => DeliveryStatus::Unassigned,
                    'driver_earning' => $fee,
                ]);

                OrderPlaced::dispatch($order);

                return ['order' => $order, 'created' => true];
            });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'cannot order from their own kitchen')) {
                throw new ApiException(409, 'own_kitchen', 'لا يمكنك الطلب من مطبخك.');
            }

            if (($exception->errorInfo[0] ?? null) === '23505' && str_contains($exception->getMessage(), 'orders_client_request_id_unique')) {
                $existing = Order::query()
                    ->where('client_request_id', $attributes['client_request_id'])
                    ->where('customer_id', $customer->id)
                    ->first();

                if ($existing !== null) {
                    return ['order' => $existing, 'created' => false];
                }

                throw new ApiException(409, 'client_request_taken', 'رقم الطلب مستخدم.');
            }

            throw $exception;
        }
    }

    private function assertCanOrder(User $customer): void
    {
        $threshold = (int) $this->setting('no_show_block_threshold', '3');

        if ($customer->no_show_count >= $threshold) {
            throw new ApiException(403, 'ordering_blocked', 'لا يمكنك الطلب حالياً.');
        }
    }

    private function address(User $customer, ?string $publicId): Address
    {
        if ($publicId !== null) {
            $address = Address::query()
                ->where('user_id', $customer->id)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->first();

            if ($address === null) {
                throw new ApiException(404, 'address_not_found', 'العنوان غير موجود.');
            }

            return $address->load('city');
        }

        if (! $customer->addresses()->exists()) {
            throw new ApiException(422, 'address_required', 'أضف عنوان توصيل أولاً.');
        }

        $address = Address::query()
            ->where('user_id', $customer->id)
            ->where('is_default', true)
            ->lockForUpdate()
            ->first();

        if ($address === null) {
            throw new ApiException(422, 'address_required', 'اختر عنوان التوصيل.');
        }

        return $address->load('city');
    }

    /**
     * @param  list<array{dish_id: string, quantity: int, notes?: ?string}>  $items
     * @return list<array{dish_id: int, name_ar: string, unit_price: string, quantity: int, line_total: string, notes: ?string, image_path: ?string, availability: AvailabilityMode}>
     */
    private function lines(Kitchen $kitchen, array $items): array
    {
        $ids = array_column($items, 'dish_id');

        if (count($ids) !== count(array_unique($ids))) {
            throw new ApiException(422, 'dish_repeated', 'كرر الطبق في سطر واحد.');
        }

        $dishes = Dish::query()
            ->where('kitchen_id', $kitchen->id)
            ->whereIn('public_id', $ids)
            ->lockForUpdate()
            ->get()
            ->keyBy('public_id');

        $lines = [];

        foreach ($items as $item) {
            $dish = $dishes->get($item['dish_id']);

            if (! $dish instanceof Dish || ! $dish->is_active) {
                throw new ApiException(422, 'dish_unavailable', 'أحد الأطباق غير متاح.');
            }

            $unitPrice = bcadd((string) $dish->price, '0', 2);
            $lineTotal = bcmul($unitPrice, (string) $item['quantity'], 2);

            $lines[] = [
                'dish_id' => (int) $dish->id,
                'name_ar' => $dish->name_ar,
                'unit_price' => $unitPrice,
                'quantity' => $item['quantity'],
                'line_total' => $lineTotal,
                'notes' => $item['notes'] ?? null,
                'image_path' => $dish->image_url,
                'availability' => $dish->availability,
            ];
        }

        return $lines;
    }

    /**
     * @param  list<array{availability: AvailabilityMode}>  $lines
     * @return array{order_type: OrderType, scheduled_for: ?Carbon}
     */
    private function schedule(Kitchen $kitchen, array $lines, mixed $scheduledFor): array
    {
        $needsSchedule = false;

        foreach ($lines as $line) {
            if (! $line['availability']->canReadyNow()) {
                $needsSchedule = true;
                break;
            }
        }

        if ($scheduledFor === null || $scheduledFor === '') {
            if ($needsSchedule) {
                throw new ApiException(422, 'scheduled_required', 'هذا الطلب يحتاج موعداً.');
            }

            return [
                'order_type' => OrderType::ReadyNow,
                'scheduled_for' => null,
            ];
        }

        if (! is_string($scheduledFor)) {
            throw new ApiException(422, 'scheduled_invalid', 'موعد الطلب غير صالح.');
        }

        if (! $kitchen->accepts_preorders) {
            throw new ApiException(409, 'preorders_closed', 'المطبخ لا يقبل الطلبات المجدولة.');
        }

        $when = Carbon::parse($scheduledFor)->utc();

        if ($when->lessThanOrEqualTo(now()) || $when->greaterThan(now()->addDays(7))) {
            throw new ApiException(422, 'scheduled_invalid', 'موعد الطلب غير صالح.');
        }

        return [
            'order_type' => OrderType::Scheduled,
            'scheduled_for' => $when,
        ];
    }

    /**
     * @param  list<array{line_total: string}>  $lines
     */
    private function subtotal(array $lines): string
    {
        $subtotal = '0.00';

        foreach ($lines as $line) {
            $subtotal = bcadd($subtotal, $line['line_total'], 2);
        }

        return $subtotal;
    }

    private function commission(string $subtotal, int $bps): string
    {
        $amount = DB::scalar(
            'select ROUND(?::numeric * ?::numeric / 10000, 0)',
            [$subtotal, $bps],
        );

        return bcadd((string) $amount, '0', 2);
    }

    private function setting(string $key, string $fallback): string
    {
        $value = DB::table('app_settings')->where('key', $key)->value('value');

        if (! is_string($value) || ! is_numeric($value)) {
            return $fallback;
        }

        return $value;
    }
}
