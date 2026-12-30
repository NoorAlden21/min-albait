<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Models\Address;
use App\Models\AuditLog;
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

class AdminKitchenOpsTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_lists_every_kitchen_and_can_filter_by_status_and_name(): void
    {
        [$token] = $this->admin('+963944000010');
        $pending = $this->kitchen('مطبخ الانتظار', KitchenStatus::Pending);
        $approved = $this->kitchen('مطبخ المعتمد', KitchenStatus::Approved);

        $this->withToken($token)->getJson('/api/v1/admin/kitchens')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($token)->getJson('/api/v1/admin/kitchens?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $pending->public_id);

        $this->withToken($token)->getJson('/api/v1/admin/kitchens?q=المعتمد')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $approved->public_id)
            ->assertJsonPath('data.0.wallet.balance', '0.00');
    }

    public function test_shows_one_kitchen_and_its_orders_with_filters(): void
    {
        [$adminToken] = $this->admin('+963944000010');
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $placedId = $this->place($customerToken, $kitchen, $dish);
        $acceptedId = $this->place($customerToken, $kitchen, $dish);
        $this->fund($kitchen);
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$acceptedId.'/accept')->assertOk();

        $this->withToken($adminToken)->getJson('/api/v1/admin/kitchens/'.$kitchen->public_id)
            ->assertOk()
            ->assertJsonPath('public_id', $kitchen->public_id)
            ->assertJsonPath('owner.phone', '+963944000002')
            ->assertJsonPath('orders_count', 2)
            ->assertJsonPath('status', 'approved');

        $this->withToken($adminToken)->getJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/orders?status=placed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $placedId);

        $this->withToken($adminToken)->getJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/orders?order_type=scheduled')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_suspends_an_approved_kitchen_and_unsuspend_returns_it_to_approved(): void
    {
        [$adminToken, $admin] = $this->admin('+963944000010');
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);
        $this->fund($kitchen);
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')->assertOk();

        $this->withToken($adminToken)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/suspend')
            ->assertOk()
            ->assertJsonPath('status', 'suspended')
            ->assertJsonPath('is_open_now', false);

        $this->assertSame(KitchenStatus::Suspended, $kitchen->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'kitchen.suspended')->where('actor_id', $admin->id)->count());

        $this->withToken($customerToken)->postJson('/api/v1/orders', [
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => [[
                'dish_id' => $dish->public_id,
                'quantity' => 1,
            ]],
        ])->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');

        $this->withToken($cookToken)->getJson('/api/v1/me/kitchen/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'preparing',
        ])->assertOk()
            ->assertJsonPath('status', 'preparing');

        $this->withToken($adminToken)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/suspend')
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        $this->withToken($adminToken)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/unsuspend')
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $this->assertSame(1, AuditLog::query()->where('action', 'kitchen.unsuspended')->count());
    }

    public function test_returns_409_when_suspending_a_pending_kitchen(): void
    {
        [$token] = $this->admin('+963944000010');
        $kitchen = $this->kitchen('مطبخ الانتظار', KitchenStatus::Pending);

        $this->withToken($token)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/suspend')
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_approved')
            ->assertJsonPath('message', 'لا يمكن إيقاف المطبخ في هذه الحالة.');

        $this->assertSame(KitchenStatus::Pending, $kitchen->fresh()->status);
    }

    public function test_returns_409_when_unsuspending_a_kitchen_that_is_not_suspended(): void
    {
        [$token] = $this->admin('+963944000010');
        $kitchen = $this->kitchen('مطبخ المعتمد', KitchenStatus::Approved);

        $this->withToken($token)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/unsuspend')
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $pending = $this->kitchen('مطبخ الانتظار', KitchenStatus::Pending);

        $this->withToken($token)->postJson('/api/v1/admin/kitchens/'.$pending->public_id.'/unsuspend')
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_suspended')
            ->assertJsonPath('message', 'المطبخ ليس موقوفاً.');
    }

    public function test_returns_404_when_the_kitchen_public_id_is_unknown(): void
    {
        [$token] = $this->admin('+963944000010');

        $this->withToken($token)->getJson('/api/v1/admin/kitchens/00000000-0000-4000-8000-000000000000')
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');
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

    private function kitchen(string $name, KitchenStatus $status): Kitchen
    {
        $city = City::query()->create([
            'name_ar' => 'دمشق '.$name,
            'is_active' => true,
        ]);

        return Kitchen::query()->create([
            'owner_id' => User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => $name,
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => $status,
        ]);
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
