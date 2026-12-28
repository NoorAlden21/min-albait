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
use App\Models\KitchenWallet;
use App\Models\Order;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class KitchenDeliveryTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_a_new_kitchen_defaults_to_kitchen_delivery(): void
    {
        [$cookToken, $kitchen] = $this->approvedCook();

        $this->withToken($cookToken)->getJson('/api/v1/me/kitchen')
            ->assertOk()
            ->assertJsonPath('delivery_mode', 'kitchen');

        $this->assertSame('kitchen', $kitchen->fresh()->delivery_mode->value);
    }

    public function test_changing_mode_does_not_rewrite_an_accepted_order(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->fund($kitchen, '10000');
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')->assertOk()
            ->assertJsonPath('delivery_mode', 'kitchen');

        $this->withToken($cookToken)->patchJson('/api/v1/me/kitchen/delivery', [
            'delivery_mode' => 'platform',
        ])->assertOk()
            ->assertJsonPath('delivery_mode', 'platform');

        $this->assertSame('kitchen', Order::query()->where('public_id', $publicId)->firstOrFail()->delivery_mode->value);
    }

    public function test_the_cook_cannot_pick_up_a_platform_order(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter('platform');
        $publicId = $this->ready($customerToken, $cookToken, $kitchen, $dish);

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'picked_up',
        ])->assertConflict()
            ->assertJsonPath('code', 'order_status_invalid');
    }

    public function test_kitchen_delivery_debits_commission_once(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->ready($customerToken, $cookToken, $kitchen, $dish);

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'picked_up',
        ])->assertOk();

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'delivered',
        ])->assertOk()
            ->assertJsonPath('status', 'delivered');

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'delivered',
        ])->assertOk();

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertSame('8560.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);
        $this->assertSame(1, WalletTransaction::query()
            ->where('order_id', $order->id)
            ->where('kind', WalletTxKind::Commission)
            ->count());
    }

    public function test_a_driver_cannot_claim_a_kitchen_delivery_order(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->ready($customerToken, $cookToken, $kitchen, $dish);
        $kitchen->load('city');
        $driver = $this->driverToken('+963944000030', $kitchen->city);

        $this->withToken($driver)->postJson('/api/v1/driver/orders/'.$publicId.'/claim')
            ->assertConflict()
            ->assertJsonPath('code', 'delivery_by_kitchen')
            ->assertJsonPath('message', 'هذا الطلب يوصله المطبخ.');
    }

    /**
     * @return array{0: string, 1: Kitchen}
     */
    private function approvedCook(): array
    {
        $token = $this->tokenFor('+963944000020');
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        UserRole::query()->create(['user_id' => $cook->id, 'role' => AppRole::Cook]);
        $kitchen = $this->kitchenFor($cook);

        return [$token, $kitchen];
    }

    /**
     * @return array{0: string, 1: string, 2: Kitchen, 3: Dish}
     */
    private function counter(string $mode = 'kitchen'): array
    {
        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        [$cookToken, $kitchen] = $this->approvedCook();
        $kitchen->forceFill(['delivery_mode' => $mode, 'is_open_now' => true])->save();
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

    private function ready(string $customerToken, string $cookToken, Kitchen $kitchen, Dish $dish): string
    {
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->fund($kitchen, '10000');
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'preparing',
        ])->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'ready_for_pickup',
        ])->assertOk();

        return $publicId;
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function driverToken(string $phone, City $city): string
    {
        $token = $this->tokenFor($phone);
        $user = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $user->id, 'role' => AppRole::Driver]);
        $this->withToken($token)->postJson('/api/v1/me/driver', [
            'city_id' => $city->public_id,
            'max_order_cash' => 100000,
            'is_online' => true,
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
}
