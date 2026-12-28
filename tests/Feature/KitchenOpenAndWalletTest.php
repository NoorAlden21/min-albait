<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class KitchenOpenAndWalletTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_opening_without_a_token(): void
    {
        $this->patchJson('/api/v1/me/kitchen/open', ['is_open_now' => true])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_opens_or_credits(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/open', ['is_open_now' => true])
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');

        $this->withToken($token)->postJson('/api/v1/admin/kitchens/'.Str::uuid().'/topups', [
            'amount' => 1000,
            'method' => 'cash',
        ])->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_returns_409_when_the_kitchen_is_not_approved(): void
    {
        $token = $this->cookToken('+963944000020', KitchenStatus::Pending);

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/open', ['is_open_now' => true])
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_approved')
            ->assertJsonPath('message', 'لا يمكن فتح المطبخ قبل اعتماده.');
    }

    public function test_an_approved_cook_can_open_and_close(): void
    {
        $token = $this->cookToken('+963944000020');

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/open', ['is_open_now' => true])
            ->assertOk()
            ->assertJsonPath('is_open_now', true);

        $this->withToken($token)->getJson('/api/v1/me/kitchen')
            ->assertOk()
            ->assertJsonPath('is_open_now', true);

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/open', ['is_open_now' => false])
            ->assertOk()
            ->assertJsonPath('is_open_now', false);
    }

    public function test_an_admin_credit_increases_the_balance_once_per_reference(): void
    {
        $admin = $this->adminToken('+963944000040');
        $cook = $this->cookToken('+963944000020');
        $kitchen = User::query()->where('phone', '+963944000020')->firstOrFail()->kitchen;

        $this->withToken($admin)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/topups', [
            'amount' => 5000,
            'method' => ' cash ',
            'reference' => 'REC-1',
        ])->assertCreated()
            ->assertJsonPath('amount', '5000.00')
            ->assertJsonPath('method', 'cash')
            ->assertJsonPath('reference', 'REC-1')
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('balance', '5000.00');

        $this->withToken($admin)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/topups', [
            'amount' => 3000,
            'method' => 'cash',
            'reference' => 'REC-1',
        ])->assertConflict()
            ->assertJsonPath('code', 'topup_reference_taken')
            ->assertJsonPath('message', 'مرجع التعبئة مستخدم.');

        $this->withToken($cook)->getJson('/api/v1/me/kitchen/wallet')
            ->assertOk()
            ->assertJsonPath('balance', '5000.00')
            ->assertJsonPath('currency', 'SYP')
            ->assertJsonPath('reserved_commission', '0.00');
    }

    public function test_accept_requires_an_open_kitchen_and_a_balance_that_covers_the_commission(): void
    {
        $admin = $this->adminToken('+963944000040');
        $cook = $this->cookToken('+963944000020');
        $customer = $this->tokenFor('+963944000001');
        $kitchen = User::query()->where('phone', '+963944000020')->firstOrFail()->kitchen;
        $this->feeTier($kitchen);
        $dish = Dish::query()->create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'كبة',
            'price' => '8000',
            'availability' => 'ready_now',
            'is_active' => true,
        ]);
        Address::query()->create([
            'user_id' => User::query()->where('phone', '+963944000001')->firstOrFail()->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);
        $order = $this->withToken($customer)->postJson('/api/v1/orders', [
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => [[
                'dish_id' => $dish->public_id,
                'quantity' => 1,
            ]],
        ])->assertCreated()->json('public_id');

        $this->withToken($admin)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/topups', [
            'amount' => 1000,
            'method' => 'cash',
            'reference' => 'REC-A',
        ])->assertCreated();

        $this->withToken($cook)->postJson('/api/v1/me/kitchen/orders/'.$order.'/accept')
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_closed');

        $this->withToken($cook)->patchJson('/api/v1/me/kitchen/open', ['is_open_now' => true])->assertOk();

        $this->withToken($cook)->postJson('/api/v1/me/kitchen/orders/'.$order.'/accept')
            ->assertConflict()
            ->assertJsonPath('code', 'wallet_short');

        $this->withToken($admin)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/topups', [
            'amount' => 500,
            'method' => 'cash',
            'reference' => 'REC-B',
        ])->assertCreated()
            ->assertJsonPath('balance', '1500.00');

        $this->withToken($cook)->postJson('/api/v1/me/kitchen/orders/'.$order.'/accept')
            ->assertOk()
            ->assertJsonPath('status', 'accepted');

        $this->withToken($cook)->getJson('/api/v1/me/kitchen/wallet')
            ->assertOk()
            ->assertJsonPath('balance', '1500.00')
            ->assertJsonPath('reserved_commission', '1440.00');
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function adminToken(string $phone): string
    {
        $token = $this->tokenFor($phone);
        $admin = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $admin->id, 'role' => AppRole::Admin]);

        return $token;
    }

    private function cookToken(string $phone, KitchenStatus $status = KitchenStatus::Approved): string
    {
        $token = $this->tokenFor($phone);
        $cook = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $cook->id, 'role' => AppRole::Cook]);
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        Kitchen::query()->create([
            'owner_id' => $cook->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => $status,
        ]);

        return $token;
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
}
