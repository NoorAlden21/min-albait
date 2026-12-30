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
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_listing_orders_without_a_token(): void
    {
        $this->getJson('/api/v1/admin/orders')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_lists_orders(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->getJson('/api/v1/admin/orders')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_lists_live_orders_and_filters_by_status_type_kitchen_and_date(): void
    {
        [$adminToken] = $this->admin('+963944000010');
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $placedId = $this->place($customerToken, $kitchen, $dish);
        $acceptedId = $this->place($customerToken, $kitchen, $dish);
        $this->fund($kitchen);
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$acceptedId.'/accept')->assertOk();

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.public_id', $acceptedId)
            ->assertJsonPath('data.0.customer.phone', '+963944000001')
            ->assertJsonPath('data.0.kitchen.public_id', $kitchen->public_id)
            ->assertJsonPath('data.0.commission_amount', '1440.00')
            ->assertJsonPath('data.0.delivery.status', 'unassigned');

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders?status=placed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $placedId);

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders?order_type=ready_now&kitchen_id='.$kitchen->public_id)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders?from='.now()->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders?from=2020-01-01&to=2020-01-02')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_shows_one_order_with_the_customer_and_kitchen(): void
    {
        [$adminToken] = $this->admin('+963944000010');
        [$customerToken, , $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders/'.$publicId)
            ->assertOk()
            ->assertJsonPath('public_id', $publicId)
            ->assertJsonPath('status', 'placed')
            ->assertJsonPath('customer.public_id', User::query()->where('phone', '+963944000001')->value('public_id'))
            ->assertJsonPath('kitchen.name_ar', 'مطبخ نور')
            ->assertJsonPath('review', null);
    }

    public function test_returns_404_when_the_order_public_id_is_unknown(): void
    {
        [$adminToken] = $this->admin('+963944000010');

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders/00000000-0000-4000-8000-000000000000')
            ->assertNotFound()
            ->assertJsonPath('code', 'order_not_found')
            ->assertJsonPath('message', 'الطلب غير موجود.');
    }

    public function test_returns_422_when_the_status_filter_is_unknown(): void
    {
        [$adminToken] = $this->admin('+963944000010');

        $this->withToken($adminToken)->getJson('/api/v1/admin/orders?status=open')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    /**
     * @return array{0: string, 1: string, 2: Kitchen, 3: Dish}
     */
    private function counter(): array
    {
        $customerToken = $this->tokenFor('+963944000001');
        $cookToken = $this->tokenFor('+963944000002');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $cook = User::query()->where('phone', '+963944000002')->firstOrFail();
        UserRole::query()->create([
            'user_id' => $cook->id,
            'role' => AppRole::Cook,
        ]);
        $city = City::query()->create([
            'name_ar' => 'دمشق',
            'is_active' => true,
        ]);
        $kitchen = Kitchen::query()->create([
            'owner_id' => $cook->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Approved,
            'is_open_now' => true,
        ]);
        DeliveryFeeTier::query()->create([
            'city_id' => $kitchen->city_id,
            'min_km' => 0,
            'max_km' => 8,
            'fee' => 1500,
        ]);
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

    private function fund(Kitchen $kitchen): void
    {
        WalletTransaction::query()->create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::SignupBonus,
            'direction' => WalletTxDirection::Credit,
            'amount' => '10000',
        ]);
    }

    /**
     * @return array{0: string, 1: User}
     */
    private function admin(string $phone): array
    {
        $token = $this->tokenFor($phone);
        $admin = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create([
            'user_id' => $admin->id,
            'role' => AppRole::Admin,
        ]);

        return [$token, $admin];
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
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
}
