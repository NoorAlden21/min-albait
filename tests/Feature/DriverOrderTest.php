<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Enums\PromoFunder;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Models\Address;
use App\Models\City;
use App\Models\Delivery;
use App\Models\DeliveryFeeTier;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class DriverOrderTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_claiming_without_a_token(): void
    {
        $this->postJson('/api/v1/driver/orders/'.Str::uuid().'/claim')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_claims(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/driver/orders/'.Str::uuid().'/claim')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_creates_a_driver_profile_once(): void
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $inactive = City::query()->create(['name_ar' => 'حمص', 'is_active' => false]);
        $token = $this->tokenFor('+963944000030');
        $this->grantDriver('+963944000030');

        $this->withToken($token)->getJson('/api/v1/me/driver')
            ->assertNotFound()
            ->assertJsonPath('code', 'driver_not_found');

        $this->withToken($token)->postJson('/api/v1/me/driver', [
            'city_id' => $inactive->public_id,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'city_unavailable');

        $this->withToken($token)->postJson('/api/v1/me/driver', [
            'city_id' => $city->public_id,
            'vehicle_type' => 'دراجة',
            'max_order_cash' => 20000,
            'is_online' => true,
        ])->assertCreated()
            ->assertJsonPath('vehicle_type', 'دراجة')
            ->assertJsonPath('is_online', true)
            ->assertJsonPath('max_order_cash', '20000.00')
            ->assertJsonPath('city.public_id', $city->public_id);

        $this->withToken($token)->postJson('/api/v1/me/driver', [
            'city_id' => $city->public_id,
        ])->assertConflict()
            ->assertJsonPath('code', 'driver_exists')
            ->assertJsonPath('message', 'لديك ملف سائق.');

        $this->withToken($token)->patchJson('/api/v1/me/driver', [
            'is_online' => false,
        ])->assertOk()
            ->assertJsonPath('is_online', false);
    }

    public function test_returns_409_when_the_driver_cannot_claim(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $kitchen->load('city');
        $driver = $this->driverToken('+963944000030', $kitchen->city, 100000, true);

        $this->withToken($driver)->postJson($this->claimUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'order_not_ready')
            ->assertJsonPath('message', 'الطلب غير جاهز للاستلام.');

        $this->grantDriver('+963944000020');
        $this->withToken($cookToken)->postJson('/api/v1/me/driver', [
            'city_id' => $kitchen->city->public_id,
            'max_order_cash' => 100000,
            'is_online' => true,
        ])->assertCreated();
        $this->withToken($cookToken)->postJson($this->claimUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'own_delivery');

        $this->grantDriver('+963944000001');
        $this->withToken($customerToken)->postJson('/api/v1/me/driver', [
            'city_id' => $kitchen->city->public_id,
            'max_order_cash' => 100000,
            'is_online' => true,
        ])->assertCreated();
        $this->withToken($customerToken)->postJson($this->claimUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'own_delivery')
            ->assertJsonPath('message', 'لا يمكنك توصيل هذا الطلب.');

        $this->ready($cookToken, $kitchen, $publicId);
        $this->withToken($driver)->patchJson('/api/v1/me/driver', [
            'is_online' => false,
        ])->assertOk();
        $this->withToken($driver)->postJson($this->claimUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'driver_offline');

        $this->withToken($driver)->patchJson('/api/v1/me/driver', [
            'is_online' => true,
            'max_order_cash' => 1000,
        ])->assertOk();
        $this->withToken($driver)->postJson($this->claimUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'cash_limit')
            ->assertJsonPath('message', 'المبلغ المطلوب أعلى من حد النقد لديك.');

        $otherCity = City::query()->create(['name_ar' => 'حلب', 'is_active' => true]);
        $this->withToken($driver)->patchJson('/api/v1/me/driver', [
            'city_id' => $otherCity->public_id,
            'max_order_cash' => 100000,
        ])->assertOk();
        $this->withToken($driver)->postJson($this->claimUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'driver_city');

        $this->withToken($driver)->patchJson('/api/v1/me/driver', [
            'city_id' => $kitchen->city->public_id,
        ])->assertOk();
        $this->withToken($driver)->postJson($this->claimUrl($publicId))->assertOk();

        $other = $this->driverToken('+963944000031', $kitchen->city, 100000, true);
        $this->withToken($other)->postJson($this->claimUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'delivery_taken');
        $this->withToken($other)->postJson($this->pickupUrl($publicId))
            ->assertNotFound()
            ->assertJsonPath('code', 'order_not_found');

        $this->withToken($driver)->postJson($this->deliverUrl($publicId))
            ->assertConflict()
            ->assertJsonPath('code', 'order_status_invalid');
    }

    public function test_claims_picks_up_and_delivers_with_one_commission_debit(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->ready($cookToken, $kitchen, $publicId);
        $kitchen->load('city');
        $driver = $this->driverToken('+963944000030', $kitchen->city, 100000, true);

        $this->withToken($driver)->getJson('/api/v1/driver/orders')
            ->assertOk()
            ->assertJsonPath('available.0.public_id', $publicId)
            ->assertJsonCount(0, 'active');

        $this->withToken($driver)->postJson($this->claimUrl($publicId))
            ->assertOk()
            ->assertJsonPath('status', 'ready_for_pickup')
            ->assertJsonPath('delivery.status', 'assigned')
            ->assertJsonPath('customer.phone', '+963944000001');

        $this->withToken($driver)->postJson($this->claimUrl($publicId))->assertOk();

        $this->withToken($driver)->getJson('/api/v1/driver/orders')
            ->assertOk()
            ->assertJsonCount(0, 'available')
            ->assertJsonPath('active.0.public_id', $publicId);

        $this->withToken($driver)->postJson($this->pickupUrl($publicId))
            ->assertOk()
            ->assertJsonPath('status', 'picked_up')
            ->assertJsonPath('delivery.status', 'picked_up');

        $this->withToken($driver)->postJson($this->pickupUrl($publicId))->assertOk();

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $delivery = Delivery::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('8000.00', $delivery->kitchen_paid_amount);
        $this->assertNotNull($delivery->kitchen_paid_at);
        $this->assertSame('10000.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);
        $this->assertSame(1, OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('status', OrderStatus::PickedUp)
            ->count());

        $this->withToken($driver)->postJson($this->deliverUrl($publicId))
            ->assertOk()
            ->assertJsonPath('status', 'delivered')
            ->assertJsonPath('delivery.status', 'delivered');

        $this->withToken($driver)->postJson($this->deliverUrl($publicId))->assertOk();

        $delivery->refresh();
        $this->assertSame('9500.00', $delivery->cash_collected);
        $this->assertSame('8560.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);
        $this->assertSame(1, WalletTransaction::query()
            ->where('order_id', $order->id)
            ->where('kind', WalletTxKind::Commission)
            ->where('direction', WalletTxDirection::Debit)
            ->where('amount', '1440.00')
            ->count());

        $this->withToken($customerToken)->getJson('/api/v1/me/orders/'.$publicId)
            ->assertOk()
            ->assertJsonPath('status', 'delivered')
            ->assertJsonPath('delivery.status', 'delivered');
    }

    public function test_credits_a_platform_discount_when_the_order_is_delivered(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->ready($cookToken, $kitchen, $publicId);
        Order::query()->where('public_id', $publicId)->firstOrFail()->forceFill([
            'discount' => '1000.00',
            'discount_funded_by' => PromoFunder::Platform,
            'kitchen_payable' => '7000.00',
            'total' => '8500.00',
            'commission_base' => '8000.00',
            'commission_amount' => '1440.00',
        ])->save();
        $kitchen->load('city');
        $driver = $this->driverToken('+963944000030', $kitchen->city, 100000, true);

        $this->withToken($driver)->postJson($this->claimUrl($publicId))->assertOk();
        $this->withToken($driver)->postJson($this->pickupUrl($publicId))->assertOk();
        $this->withToken($driver)->postJson($this->deliverUrl($publicId))->assertOk();

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertSame('9560.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);
        $this->assertSame(1, WalletTransaction::query()
            ->where('order_id', $order->id)
            ->where('kind', WalletTxKind::PromoCredit)
            ->where('amount', '1000.00')
            ->count());
        $this->assertSame('7000.00', Delivery::query()->where('order_id', $order->id)->firstOrFail()->kitchen_paid_amount);
    }

    /**
     * @return array{0: string, 1: string, 2: Kitchen, 3: Dish}
     */
    private function counter(): array
    {
        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $cookToken = $this->tokenFor('+963944000020');
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        UserRole::query()->create(['user_id' => $cook->id, 'role' => AppRole::Cook]);
        $kitchen = $this->kitchenFor($cook);
        $this->feeTier($kitchen);
        $dish = Dish::query()->create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'كبة',
            'price' => '8000',
            'availability' => 'ready_now',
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

    private function grantDriver(string $phone): void
    {
        $user = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $user->id, 'role' => AppRole::Driver]);
    }

    private function driverToken(string $phone, City $city, int $cash, bool $online): string
    {
        $token = $this->tokenFor($phone);
        $this->grantDriver($phone);
        $this->withToken($token)->postJson('/api/v1/me/driver', [
            'city_id' => $city->public_id,
            'max_order_cash' => $cash,
            'is_online' => $online,
        ])->assertCreated();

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
            'is_open_now' => true,
            'delivery_mode' => 'platform',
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

    private function ready(string $cookToken, Kitchen $kitchen, string $publicId): void
    {
        $this->fund($kitchen, '10000');
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'preparing',
        ])->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'ready_for_pickup',
        ])->assertOk();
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

    private function claimUrl(string $publicId): string
    {
        return '/api/v1/driver/orders/'.$publicId.'/claim';
    }

    private function pickupUrl(string $publicId): string
    {
        return '/api/v1/driver/orders/'.$publicId.'/pickup';
    }

    private function deliverUrl(string $publicId): string
    {
        return '/api/v1/driver/orders/'.$publicId.'/deliver';
    }
}
