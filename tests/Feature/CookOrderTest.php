<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PromoFunder;
use App\Enums\PromoType;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class CookOrderTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_accepting_without_a_token(): void
    {
        $this->postJson('/api/v1/me/kitchen/orders/'.Str::uuid().'/accept')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_accepts(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/me/kitchen/orders/'.Str::uuid().'/accept')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_returns_404_for_another_kitchens_order(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $other = $this->cookToken('+963944000021');

        $this->withToken($other)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');

        $this->kitchenFor(User::query()->where('phone', '+963944000021')->firstOrFail());

        $this->withToken($other)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')
            ->assertNotFound()
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_returns_409_when_the_kitchen_cannot_accept(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->fund($kitchen, '10000');
        $kitchen->forceFill(['status' => KitchenStatus::Pending])->save();

        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_approved')
            ->assertJsonPath('message', 'لا يمكن قبول الطلب قبل اعتماد المطبخ.');

        $kitchen->forceFill(['status' => KitchenStatus::Approved])->save();

        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_closed')
            ->assertJsonPath('message', 'المطبخ مغلق.');

        $this->assertSame(OrderStatus::Placed, Order::query()->where('public_id', $publicId)->firstOrFail()->status);
    }

    public function test_returns_409_when_the_wallet_cannot_cover_the_commission(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $first = $this->place($customerToken, $kitchen, $dish);
        $second = $this->place($customerToken, $kitchen, $dish);
        $this->open($kitchen);

        $this->withToken($cookToken)->postJson($this->acceptUrl($first))
            ->assertConflict()
            ->assertJsonPath('code', 'wallet_short');

        $this->fund($kitchen, '1440');
        $this->withToken($cookToken)->postJson($this->acceptUrl($first))->assertOk();

        $this->withToken($cookToken)->postJson($this->acceptUrl($second))
            ->assertConflict()
            ->assertJsonPath('code', 'wallet_short')
            ->assertJsonPath('message', 'رصيد المحفظة لا يكفي لقبول الطلب.');

        $this->assertSame('1440.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);
        $this->assertSame(0, WalletTransaction::query()->where('kind', WalletTxKind::Commission)->count());
        $this->assertSame(OrderStatus::Placed, Order::query()->where('public_id', $second)->firstOrFail()->status);
    }

    public function test_accepts_a_placed_order_without_debiting_the_wallet(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->open($kitchen);
        $this->fund($kitchen, '10000');

        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))
            ->assertOk()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('commission_amount', '1440.00')
            ->assertJsonPath('estimated_ready_at', null)
            ->assertJsonPath('customer.phone', '+963944000001');

        $this->withToken($cookToken)->getJson('/api/v1/me/kitchen/orders')
            ->assertOk()
            ->assertJsonPath('data.0.commission_amount', '1440.00');

        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))
            ->assertOk()
            ->assertJsonPath('status', 'accepted');

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertSame(1, OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('status', OrderStatus::Accepted)
            ->count());
        $this->assertSame('10000.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);

        $this->withToken($customerToken)->getJson('/api/v1/me/orders/'.$publicId)
            ->assertOk()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonMissingPath('commission_amount');
    }

    public function test_accept_sets_estimated_ready_at_from_prep_minutes_once(): void
    {
        $this->travelTo('2026-12-13 19:00:00');
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->open($kitchen);
        $this->fund($kitchen, '10000');

        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId), [
            'prep_minutes' => 30,
        ])->assertOk()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('estimated_ready_at', '2026-12-13T19:30:00.000000Z');

        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId), [
            'prep_minutes' => 90,
        ])->assertOk()
            ->assertJsonPath('estimated_ready_at', '2026-12-13T19:30:00.000000Z');

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertSame(1, OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('status', OrderStatus::Accepted)
            ->count());

        $this->withToken($customerToken)->getJson('/api/v1/me/orders/'.$publicId)
            ->assertOk()
            ->assertJsonPath('estimated_ready_at', '2026-12-13T19:30:00.000000Z');
    }

    public function test_customer_cancels_a_placed_order_and_releases_a_redemption(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $promotion = Promotion::query()->create([
            'type' => PromoType::Fixed,
            'value' => '1000',
            'funded_by' => PromoFunder::Platform,
            'starts_at' => now()->subHour(),
            'used_count' => 1,
        ]);
        PromotionRedemption::query()->create([
            'promotion_id' => $promotion->id,
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'discount_applied' => '1000.00',
        ]);

        $this->postJson('/api/v1/me/orders/'.$publicId.'/cancel')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $other = $this->tokenFor('+963944000099');
        $this->withToken($other)->postJson('/api/v1/me/orders/'.$publicId.'/cancel')
            ->assertNotFound()
            ->assertJsonPath('code', 'order_not_found');

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/cancel', [
            'reason' => 'غيّرت رأيي',
        ])->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/cancel', [
            'reason' => 'سبب آخر',
        ])->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $order->refresh();
        $this->assertSame($customer->id, (int) $order->cancelled_by);
        $this->assertNotNull($order->cancelled_at);
        $this->assertSame(1, OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('status', OrderStatus::Cancelled)
            ->where('reason', 'غيّرت رأيي')
            ->count());
        $this->assertNotNull($order->redemption()->firstOrFail()->reversed_at);
        $this->assertSame(0, $promotion->fresh()->used_count);

        $this->open($kitchen);
        $this->fund($kitchen, '10000');
        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'order_not_placed');
    }

    public function test_returns_409_when_the_customer_cancels_after_accept(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->open($kitchen);
        $this->fund($kitchen, '10000');
        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))->assertOk();

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/cancel')
            ->assertConflict()
            ->assertJsonPath('code', 'order_not_placed')
            ->assertJsonPath('message', 'لا يمكن إلغاء الطلب في هذه الحالة.');

        $this->assertSame(OrderStatus::Accepted, Order::query()->where('public_id', $publicId)->firstOrFail()->status);
    }

    public function test_returns_409_when_the_kitchen_is_at_its_active_cap(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $kitchen->forceFill(['max_active_orders' => 1])->save();
        $first = $this->place($customerToken, $kitchen, $dish);
        $second = $this->place($customerToken, $kitchen, $dish);
        $this->open($kitchen);
        $this->fund($kitchen, '100000');

        $this->withToken($cookToken)->postJson($this->acceptUrl($first))->assertOk();

        $this->withToken($cookToken)->postJson($this->acceptUrl($second))
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_busy')
            ->assertJsonPath('message', 'المطبخ وصل إلى حد الطلبات النشطة.');
    }

    public function test_rejects_a_placed_order_and_releases_a_redemption(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $promotion = Promotion::query()->create([
            'type' => PromoType::Fixed,
            'value' => '1000',
            'funded_by' => PromoFunder::Platform,
            'starts_at' => now()->subHour(),
            'used_count' => 1,
        ]);
        PromotionRedemption::query()->create([
            'promotion_id' => $promotion->id,
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'discount_applied' => '1000.00',
        ]);

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/reject', [
            'reason' => 'نفدت الكمية',
        ])->assertOk()
            ->assertJsonPath('status', 'rejected');

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/reject', [
            'reason' => 'سبب آخر',
        ])->assertOk();

        $this->assertSame(1, OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('status', OrderStatus::Rejected)
            ->where('reason', 'نفدت الكمية')
            ->count());
        $this->assertNotNull($order->redemption()->firstOrFail()->reversed_at);
        $this->assertSame(0, $promotion->fresh()->used_count);
        $this->assertSame(0, WalletTransaction::query()->where('kind', WalletTxKind::Commission)->count());
    }

    public function test_returns_409_when_rejecting_an_accepted_order(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->open($kitchen);
        $this->fund($kitchen, '10000');
        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))->assertOk();

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/reject')
            ->assertConflict()
            ->assertJsonPath('code', 'order_not_placed')
            ->assertJsonPath('message', 'لا يمكن رفض الطلب في هذه الحالة.');
    }

    public function test_moves_an_accepted_order_to_preparing_and_then_ready_for_pickup(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);

        $this->withToken($cookToken)->postJson($this->statusUrl($publicId), [
            'status' => 'preparing',
        ])->assertConflict()
            ->assertJsonPath('code', 'order_status_invalid');

        $this->open($kitchen);
        $this->fund($kitchen, '10000');
        $this->withToken($cookToken)->postJson($this->acceptUrl($publicId))->assertOk();

        $this->withToken($cookToken)->postJson($this->statusUrl($publicId), [
            'status' => 'ready_for_pickup',
        ])->assertConflict()
            ->assertJsonPath('code', 'order_status_invalid')
            ->assertJsonPath('message', 'لا يمكن تغيير حالة الطلب.');

        $this->withToken($cookToken)->postJson($this->statusUrl($publicId), [
            'status' => 'preparing',
        ])->assertOk()
            ->assertJsonPath('status', 'preparing');

        $this->withToken($cookToken)->postJson($this->statusUrl($publicId), [
            'status' => 'ready_for_pickup',
        ])->assertOk()
            ->assertJsonPath('status', 'ready_for_pickup');

        $this->withToken($cookToken)->postJson($this->statusUrl($publicId), [
            'status' => 'ready_for_pickup',
        ])->assertOk();

        $this->withToken($cookToken)->postJson($this->statusUrl($publicId), [
            'status' => 'picked_up',
        ])->assertOk()
            ->assertJsonPath('status', 'picked_up')
            ->assertJsonPath('delivery_mode', 'kitchen');

        $this->withToken($cookToken)->postJson($this->statusUrl($publicId), [
            'status' => 'delivered',
        ])->assertOk()
            ->assertJsonPath('status', 'delivered');

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(1, OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('status', OrderStatus::ReadyForPickup)
            ->count());
        $this->assertSame('8560.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);
    }

    public function test_returns_409_when_a_scheduled_order_is_not_allowed(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $first = $this->place($customerToken, $kitchen, $dish);
        $second = $this->place($customerToken, $kitchen, $dish);
        Order::query()->whereIn('public_id', [$first, $second])->update([
            'order_type' => OrderType::Scheduled->value,
            'scheduled_for' => now()->addHour(),
        ]);
        $this->open($kitchen);
        $this->fund($kitchen, '10000');
        $kitchen->forceFill(['accepts_preorders' => false])->save();

        $this->withToken($cookToken)->postJson($this->acceptUrl($first))
            ->assertConflict()
            ->assertJsonPath('code', 'preorders_closed')
            ->assertJsonPath('message', 'المطبخ لا يقبل الطلبات المجدولة.');

        $kitchen->forceFill([
            'accepts_preorders' => true,
            'max_preorders_per_day' => 1,
        ])->save();

        $this->withToken($cookToken)->postJson($this->acceptUrl($first))->assertOk();

        $this->withToken($cookToken)->postJson($this->acceptUrl($second))
            ->assertConflict()
            ->assertJsonPath('code', 'preorder_limit')
            ->assertJsonPath('message', 'وصل المطبخ إلى حد الطلبات المجدولة لهذا اليوم.');
    }

    /**
     * @return array{0: string, 1: string, 2: Kitchen, 3: Dish}
     */
    private function counter(): array
    {
        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $cookToken = $this->cookToken('+963944000020');
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        $kitchen = $this->kitchenFor($cook);
        $this->feeTier($kitchen);
        $dish = Dish::query()->create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'كبة',
            'price' => '8000',
            'is_active' => true,
        ]);
        Address::query()->create([
            'user_id' => $customer->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);

        return [$customerToken, $cookToken, $kitchen, $dish];
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function cookToken(string $phone): string
    {
        $token = $this->tokenFor($phone);
        $user = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $user->id, 'role' => AppRole::Cook]);

        return $token;
    }

    private function kitchenFor(User $owner): Kitchen
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);

        return Kitchen::query()->create([
            'owner_id' => $owner->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Approved,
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

    private function place(string $token, Kitchen $kitchen, Dish $dish): string
    {
        return $this->withToken($token)->postJson('/api/v1/orders', [
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => [[
                'dish_id' => $dish->public_id,
                'quantity' => 1,
            ]],
        ])->assertCreated()->json('public_id');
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

    private function open(Kitchen $kitchen): void
    {
        $kitchen->forceFill(['is_open_now' => true])->save();
    }

    private function acceptUrl(string $publicId): string
    {
        return '/api/v1/me/kitchen/orders/'.$publicId.'/accept';
    }

    private function statusUrl(string $publicId): string
    {
        return '/api/v1/me/kitchen/orders/'.$publicId.'/status';
    }
}
