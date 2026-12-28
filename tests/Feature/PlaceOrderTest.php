<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class PlaceOrderTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_placing_without_a_token(): void
    {
        $this->postJson('/api/v1/orders', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_422_address_required_when_the_customer_has_no_address(): void
    {
        $token = $this->tokenFor('+963944000001');
        $kitchen = $this->kitchen();

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'address_required')
            ->assertJsonPath('message', 'أضف عنوان توصيل أولاً.');
    }

    public function test_returns_422_address_required_when_no_address_is_chosen_and_none_is_default(): void
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen();
        Address::query()->create([
            'user_id' => $customer->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => false,
        ]);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'address_required')
            ->assertJsonPath('message', 'اختر عنوان التوصيل.');
    }

    public function test_places_an_order_on_the_default_address_and_a_retry_returns_the_same_order(): void
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen();
        $this->feeTier($kitchen);
        $dish = $this->dish($kitchen, '8000');
        $this->address($customer, $kitchen);

        $body = $this->payload($kitchen, [$this->item($dish, 2)]);
        $created = $this->withToken($token)->postJson('/api/v1/orders', $body)
            ->assertCreated()
            ->assertJsonPath('status', 'placed')
            ->assertJsonPath('payment_method', 'cod')
            ->assertJsonPath('subtotal', '16000.00')
            ->assertJsonPath('discount', '0.00')
            ->assertJsonPath('kitchen_payable', '16000.00')
            ->assertJsonPath('delivery_fee', '1500.00')
            ->assertJsonPath('total', '17500.00')
            ->assertJsonPath('delivery.status', 'unassigned')
            ->assertJsonPath('address.street_text', 'حي البرامكة')
            ->assertJsonPath('address.distance_source', 'straight_line')
            ->assertJsonPath('items.0.quantity', 2)
            ->assertJsonPath('items.0.line_total', '16000.00');

        $this->assertStringStartsWith('MB-', (string) $created->json('order_number'));
        $this->assertFalse($kitchen->fresh()->is_open_now);
        $order = Order::query()->firstOrFail();
        $this->assertSame(1800, $order->commission_bps);
        $this->assertSame('2880.00', $order->commission_amount);
        $this->assertSame(0, $order->road_distance_meters);
        $this->assertSame(1, Order::query()->count());

        $this->withToken($token)->postJson('/api/v1/orders', $body)
            ->assertOk()
            ->assertJsonPath('public_id', $created->json('public_id'));

        $this->assertSame(1, Order::query()->count());

        $this->withToken($token)->getJson('/api/v1/me/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $created->json('public_id'));

        $this->withToken($token)->getJson('/api/v1/me/orders/'.$created->json('public_id'))
            ->assertOk()
            ->assertJsonPath('order_number', $created->json('order_number'));
    }

    public function test_returns_404_for_another_customers_address_or_order(): void
    {
        $token = $this->tokenFor('+963944000001');
        $kitchen = $this->kitchen();
        $this->feeTier($kitchen);
        $dish = $this->dish($kitchen, '8000');
        $address = $this->address(User::factory()->create(), $kitchen);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen, [$this->item($dish)], [
            'address_id' => $address->public_id,
        ]))->assertNotFound()
            ->assertJsonPath('code', 'address_not_found');

        $this->withToken($token)->getJson('/api/v1/me/orders/'.$address->public_id)
            ->assertNotFound()
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_returns_409_when_the_customer_orders_from_their_own_kitchen(): void
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen($customer);
        $this->feeTier($kitchen);
        $dish = $this->dish($kitchen, '8000');
        $this->address($customer, $kitchen);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen, [$this->item($dish)]))
            ->assertConflict()
            ->assertJsonPath('code', 'own_kitchen')
            ->assertJsonPath('message', 'لا يمكنك الطلب من مطبخك.');
    }

    public function test_returns_404_when_the_kitchen_is_not_approved(): void
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen(status: KitchenStatus::Pending);
        $this->address($customer, $kitchen);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen))
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');
    }

    public function test_returns_422_when_the_dish_is_inactive_or_the_distance_has_no_fee(): void
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen();
        $this->address($customer, $kitchen);
        $dish = $this->dish($kitchen, '8000', false);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen, [$this->item($dish)]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'dish_unavailable')
            ->assertJsonPath('message', 'أحد الأطباق غير متاح.');

        $active = $this->dish($kitchen, '8000');

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen, [$this->item($active)]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'delivery_unavailable')
            ->assertJsonPath('message', 'لا يوجد توصيل لهذه المسافة.');
    }

    public function test_returns_422_when_the_address_is_in_another_city(): void
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen();
        $this->feeTier($kitchen);
        $dish = $this->dish($kitchen, '8000');
        $other = City::query()->create(['name_ar' => 'حلب', 'is_active' => true]);
        $address = Address::query()->create([
            'user_id' => $customer->id,
            'city_id' => $other->id,
            'street_text' => 'العزيزية',
            'latitude' => 36.2,
            'longitude' => 37.1,
            'is_default' => true,
        ]);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen, [$this->item($dish)], [
            'address_id' => $address->public_id,
        ]))->assertUnprocessable()
            ->assertJsonPath('code', 'city_mismatch')
            ->assertJsonPath('message', 'العنوان خارج مدينة المطبخ.');
    }

    public function test_returns_403_when_no_shows_block_ordering(): void
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $customer->forceFill(['no_show_count' => 3])->save();
        $kitchen = $this->kitchen();
        $this->feeTier($kitchen);
        $this->address($customer, $kitchen);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen))
            ->assertForbidden()
            ->assertJsonPath('code', 'ordering_blocked')
            ->assertJsonPath('message', 'لا يمكنك الطلب حالياً.');
    }

    public function test_the_cook_can_list_the_placed_order(): void
    {
        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $cookToken = $this->tokenFor('+963944000020');
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        UserRole::query()->create(['user_id' => $cook->id, 'role' => AppRole::Cook]);
        $kitchen = $this->kitchen($cook);
        $this->feeTier($kitchen);
        $dish = $this->dish($kitchen, '8000');
        $this->address($customer, $kitchen);

        $created = $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, [$this->item($dish)]))
            ->assertCreated();

        $this->withToken($cookToken)->getJson('/api/v1/me/kitchen/orders')
            ->assertOk()
            ->assertJsonPath('data.0.public_id', $created->json('public_id'))
            ->assertJsonPath('data.0.customer.phone', '+963944000001');

        $this->withToken($customerToken)->getJson('/api/v1/me/kitchen/orders')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_a_repeated_dish_or_a_reused_client_request_id_is_refused(): void
    {
        $token = $this->tokenFor('+963944000001');
        $other = $this->tokenFor('+963944000030');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen();
        $this->feeTier($kitchen);
        $dish = $this->dish($kitchen, '8000');
        $this->address($customer, $kitchen);
        $item = $this->item($dish);

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen, [$item, $item]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'dish_repeated')
            ->assertJsonPath('message', 'كرر الطبق في سطر واحد.');

        $body = $this->payload($kitchen, [$item]);
        $this->withToken($token)->postJson('/api/v1/orders', $body)->assertCreated();

        $this->withToken($other)->postJson('/api/v1/orders', $body)
            ->assertConflict()
            ->assertJsonPath('code', 'client_request_taken')
            ->assertJsonPath('message', 'رقم الطلب مستخدم.');
    }

    public function test_returns_422_when_items_are_empty(): void
    {
        $token = $this->tokenFor('+963944000001');
        $kitchen = $this->kitchen();

        $this->withToken($token)->postJson('/api/v1/orders', $this->payload($kitchen, []))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function kitchen(?User $owner = null, KitchenStatus $status = KitchenStatus::Approved): Kitchen
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);

        return Kitchen::query()->create([
            'owner_id' => $owner?->id ?? User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => $status,
        ]);
    }

    private function dish(Kitchen $kitchen, string $price, bool $active = true): Dish
    {
        return Dish::query()->create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'كبة',
            'price' => $price,
            'availability' => 'ready_now',
            'is_active' => $active,
        ]);
    }

    private function feeTier(Kitchen $kitchen): void
    {
        DeliveryFeeTier::query()->create([
            'city_id' => $kitchen->city_id,
            'min_km' => 0,
            'max_km' => 8,
            'fee' => 1500,
        ]);
    }

    private function address(User $customer, Kitchen $kitchen): Address
    {
        return Address::query()->create([
            'user_id' => $customer->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>|null  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Kitchen $kitchen, ?array $items = null, array $overrides = []): array
    {
        return array_merge([
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => $items ?? [[
                'dish_id' => (string) Str::uuid(),
                'quantity' => 1,
            ]],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Dish $dish, int $quantity = 1): array
    {
        return [
            'dish_id' => $dish->public_id,
            'quantity' => $quantity,
        ];
    }
}
