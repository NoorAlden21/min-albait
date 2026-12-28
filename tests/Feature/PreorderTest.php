<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class PreorderTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_cook_creates_a_preorder_dish_by_default_and_can_mark_it_ready_now(): void
    {
        [$token, $kitchen] = $this->cook();

        $created = $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
            'preorder_lead_hours' => 24,
        ])->assertCreated()
            ->assertJsonPath('availability', 'preorder')
            ->assertJsonPath('preorder_lead_hours', 24);

        $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'availability' => 'both',
            'prep_minutes' => 90,
        ])->assertOk()
            ->assertJsonPath('availability', 'both')
            ->assertJsonPath('prep_minutes', 90);

        $this->assertSame('both', Dish::query()->where('public_id', $created->json('public_id'))->firstOrFail()->availability->value);
        $this->assertSame($kitchen->id, Dish::query()->where('public_id', $created->json('public_id'))->firstOrFail()->kitchen_id);
    }

    public function test_ready_now_filter_hides_preorder_kitchens_and_dishes(): void
    {
        [$customerToken, $kitchen] = $this->customerKitchen();
        $ready = $this->dish($kitchen, 'ready_now', 30);
        $preorder = $this->dish($kitchen, 'preorder', null, 24);
        $preorderOnly = $this->kitchen($kitchen->city, 'مطبخ مسبق');
        $this->dish($preorderOnly, 'preorder');

        $this->withToken($customerToken)->getJson('/api/v1/kitchens')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'public_id' => $kitchen->public_id,
                'has_ready_now' => true,
                'prep_minutes' => 30,
                'accepts_preorders' => true,
            ]);

        $this->withToken($customerToken)->getJson('/api/v1/kitchens?ready_now=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $kitchen->public_id)
            ->assertJsonMissing(['public_id' => $preorderOnly->public_id]);

        $this->withToken($customerToken)->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/dishes?ready_now=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $ready->public_id)
            ->assertJsonMissing(['public_id' => $preorder->public_id]);
    }

    public function test_places_a_scheduled_order_even_when_lead_hours_are_longer_than_the_wait(): void
    {
        $this->freezeTime();
        [$customerToken, $kitchen] = $this->customerKitchen();
        $dish = $this->dish($kitchen, 'preorder', null, 24);
        $when = now()->addHours(12)->utc()->toJSON();

        $created = $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish, [
            'scheduled_for' => $when,
        ]))->assertCreated()
            ->assertJsonPath('order_type', 'scheduled')
            ->assertJsonPath('scheduled_for', $when)
            ->assertJsonPath('status', 'placed');

        $order = Order::query()->where('public_id', $created->json('public_id'))->firstOrFail();
        $this->assertSame('scheduled', $order->order_type->value);
        $this->assertTrue($order->scheduled_for?->equalTo(now()->addHours(12)));
    }

    public function test_returns_422_when_a_preorder_dish_has_no_schedule(): void
    {
        [$customerToken, $kitchen] = $this->customerKitchen();
        $dish = $this->dish($kitchen, 'preorder');

        $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'scheduled_required')
            ->assertJsonPath('message', 'هذا الطلب يحتاج موعداً.');
    }

    public function test_a_both_dish_can_be_ordered_ready_now(): void
    {
        [$customerToken, $kitchen] = $this->customerKitchen();
        $dish = $this->dish($kitchen, 'both');

        $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish))
            ->assertCreated()
            ->assertJsonPath('order_type', 'ready_now')
            ->assertJsonPath('scheduled_for', null);
    }

    public function test_returns_422_when_the_schedule_is_in_the_past_or_beyond_a_week(): void
    {
        $this->freezeTime();
        [$customerToken, $kitchen] = $this->customerKitchen();
        $dish = $this->dish($kitchen, 'preorder');

        $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish, [
            'scheduled_for' => now()->subHour()->utc()->toJSON(),
        ]))->assertUnprocessable()
            ->assertJsonPath('code', 'scheduled_invalid')
            ->assertJsonPath('message', 'موعد الطلب غير صالح.');

        $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish, [
            'scheduled_for' => now()->addDays(8)->utc()->toJSON(),
        ]))->assertUnprocessable()
            ->assertJsonPath('code', 'scheduled_invalid');
    }

    public function test_returns_409_when_the_kitchen_does_not_accept_preorders(): void
    {
        [$customerToken, $kitchen] = $this->customerKitchen();
        $kitchen->forceFill(['accepts_preorders' => false])->save();
        $dish = $this->dish($kitchen, 'preorder');

        $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish, [
            'scheduled_for' => now()->addDay()->utc()->toJSON(),
        ]))->assertConflict()
            ->assertJsonPath('code', 'preorders_closed')
            ->assertJsonPath('message', 'المطبخ لا يقبل الطلبات المجدولة.');
    }

    public function test_closed_kitchen_can_accept_a_scheduled_order(): void
    {
        [$customerToken, $cookToken, $kitchen] = $this->cookCounter();
        $dish = $this->dish($kitchen, 'preorder');
        $publicId = $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish, [
            'scheduled_for' => now()->addDay()->utc()->toJSON(),
        ]))->assertCreated()->json('public_id');
        $this->fund($kitchen, '10000');

        $this->assertFalse($kitchen->fresh()->is_open_now);

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')
            ->assertOk()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('order_type', 'scheduled');
    }

    public function test_ready_for_pickup_does_not_keep_the_kitchen_busy(): void
    {
        [$customerToken, $cookToken, $kitchen] = $this->cookCounter();
        $kitchen->forceFill(['max_active_orders' => 1, 'is_open_now' => true])->save();
        $dish = $this->dish($kitchen, 'ready_now');
        $first = $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish))
            ->assertCreated()->json('public_id');
        $second = $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $dish))
            ->assertCreated()->json('public_id');
        $this->fund($kitchen, '100000');

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$first.'/accept')->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$first.'/status', [
            'status' => 'preparing',
        ])->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$first.'/status', [
            'status' => 'ready_for_pickup',
        ])->assertOk();

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$second.'/accept')
            ->assertOk()
            ->assertJsonPath('status', 'accepted');
    }

    public function test_a_future_accepted_preorder_does_not_occupy_a_cooking_slot(): void
    {
        $this->freezeTime();
        [$customerToken, $cookToken, $kitchen] = $this->cookCounter();
        $kitchen->forceFill(['max_active_orders' => 1, 'is_open_now' => true])->save();
        $preorder = $this->dish($kitchen, 'preorder');
        $ready = $this->dish($kitchen, 'ready_now');
        $scheduled = $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $preorder, [
            'scheduled_for' => now()->addDays(4)->utc()->toJSON(),
        ]))->assertCreated()->json('public_id');
        $readyNow = $this->withToken($customerToken)->postJson('/api/v1/orders', $this->payload($kitchen, $ready))
            ->assertCreated()->json('public_id');
        $this->fund($kitchen, '100000');

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$scheduled.'/accept')->assertOk();

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$readyNow.'/accept')
            ->assertOk()
            ->assertJsonPath('status', 'accepted');
    }

    public function test_cook_can_turn_preorders_off(): void
    {
        [$token] = $this->cook();

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/preorders', [
            'accepts_preorders' => false,
        ])->assertOk()
            ->assertJsonPath('accepts_preorders', false);

        $this->assertFalse(Kitchen::query()->firstOrFail()->accepts_preorders);
    }

    /**
     * @return array{0: string, 1: Kitchen}
     */
    private function cook(): array
    {
        $token = $this->tokenFor('+963944000020');
        $user = User::query()->where('phone', '+963944000020')->firstOrFail();
        UserRole::query()->create(['user_id' => $user->id, 'role' => AppRole::Cook]);
        $kitchen = $this->kitchen(City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]), 'مطبخ نور', $user);

        return [$token, $kitchen];
    }

    /**
     * @return array{0: string, 1: Kitchen}
     */
    private function customerKitchen(): array
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $this->kitchen($city, 'مطبخ نور');
        $this->feeTier($kitchen);
        $this->address($customer, $kitchen);

        return [$token, $kitchen];
    }

    /**
     * @return array{0: string, 1: string, 2: Kitchen}
     */
    private function cookCounter(): array
    {
        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $cookToken = $this->tokenFor('+963944000020');
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        UserRole::query()->create(['user_id' => $cook->id, 'role' => AppRole::Cook]);
        $kitchen = $this->kitchen(City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]), 'مطبخ نور', $cook);
        $this->feeTier($kitchen);
        $this->address($customer, $kitchen);

        return [$customerToken, $cookToken, $kitchen];
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function kitchen(City $city, string $name, ?User $owner = null): Kitchen
    {
        return Kitchen::query()->create([
            'owner_id' => $owner?->id ?? User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => $name,
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Approved,
        ]);
    }

    private function dish(Kitchen $kitchen, string $availability, ?int $prepMinutes = null, ?int $leadHours = null): Dish
    {
        return Dish::query()->create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'كبة',
            'price' => '8000',
            'availability' => $availability,
            'prep_minutes' => $prepMinutes,
            'preorder_lead_hours' => $leadHours,
            'is_active' => true,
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

    private function address(User $customer, Kitchen $kitchen): void
    {
        Address::query()->create([
            'user_id' => $customer->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Kitchen $kitchen, Dish $dish, array $overrides = []): array
    {
        return array_merge([
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => [[
                'dish_id' => $dish->public_id,
                'quantity' => 1,
            ]],
        ], $overrides);
    }

    private function fund(Kitchen $kitchen, string $amount): void
    {
        WalletTransaction::query()->create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::SignupBonus,
            'direction' => WalletTxDirection::Credit,
            'amount' => $amount,
        ]);
    }
}
