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

class AdminCityTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_creating_a_city_without_a_token(): void
    {
        $this->postJson('/api/v1/admin/cities', ['name_ar' => 'دمشق'])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_creates_a_city(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/admin/cities', ['name_ar' => 'دمشق'])
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_creates_a_city_and_hides_it_when_inactive(): void
    {
        $token = $this->adminToken('+963944000040');

        $created = $this->withToken($token)->postJson('/api/v1/admin/cities', [
            'name_ar' => ' دمشق ',
            'name_en' => 'Damascus',
        ])->assertCreated()
            ->assertJsonPath('name_ar', 'دمشق')
            ->assertJsonPath('name_en', 'Damascus')
            ->assertJsonPath('is_active', true);

        $this->getJson('/api/v1/cities')
            ->assertOk()
            ->assertJsonFragment(['public_id' => $created->json('public_id')]);

        $this->withToken($token)->patchJson('/api/v1/admin/cities/'.$created->json('public_id'), [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('is_active', false);

        $this->getJson('/api/v1/cities')
            ->assertOk()
            ->assertJsonMissing(['public_id' => $created->json('public_id')]);

        $this->withToken($token)->postJson('/api/v1/admin/cities', ['name_ar' => 'دمشق'])
            ->assertConflict()
            ->assertJsonPath('code', 'city_exists')
            ->assertJsonPath('message', 'المدينة موجودة.');
    }

    public function test_saves_kilometer_bands_and_refuses_an_overlap(): void
    {
        $token = $this->adminToken('+963944000040');
        $cityId = $this->withToken($token)->postJson('/api/v1/admin/cities', [
            'name_ar' => 'دمشق',
        ])->assertCreated()->json('public_id');

        $first = $this->withToken($token)->postJson($this->tiersUrl($cityId), [
            'min_km' => 0,
            'max_km' => 1,
            'fee' => 1500,
        ])->assertCreated()
            ->assertJsonPath('min_km', '0.00')
            ->assertJsonPath('max_km', '1.00')
            ->assertJsonPath('fee', '1500.00')
            ->assertJsonPath('is_active', true);

        $this->withToken($token)->patchJson('/api/v1/admin/fee-tiers/'.$first->json('public_id'), [
            'min_km' => 5,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'fee_tier_range')
            ->assertJsonPath('message', 'النطاق غير صالح.');

        $this->withToken($token)->postJson($this->tiersUrl($cityId), [
            'min_km' => 1,
            'max_km' => 2,
            'fee' => 2000,
        ])->assertCreated();

        $this->withToken($token)->postJson($this->tiersUrl($cityId), [
            'min_km' => 0,
            'max_km' => 2,
            'fee' => 1800,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'fee_tier_overlap')
            ->assertJsonPath('message', 'لا تتداخل نطاقات التوصيل.');

        $this->assertSame(2, DeliveryFeeTier::query()->count());

        $this->withToken($token)->patchJson('/api/v1/admin/fee-tiers/'.$first->json('public_id'), [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('is_active', false);

        $this->withToken($token)->postJson($this->tiersUrl($cityId), [
            'min_km' => 0,
            'max_km' => 1,
            'fee' => 1600,
        ])->assertCreated();

        $this->withToken($token)->getJson($this->tiersUrl($cityId))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.min_km', '0.00');
    }

    public function test_returns_404_for_an_unknown_city_or_band(): void
    {
        $token = $this->adminToken('+963944000040');

        $this->withToken($token)->postJson('/api/v1/admin/cities/'.Str::uuid().'/fee-tiers', [
            'min_km' => 0,
            'max_km' => 1,
            'fee' => 1500,
        ])->assertNotFound()
            ->assertJsonPath('code', 'city_unavailable')
            ->assertJsonPath('message', 'المدينة غير متاحة.');

        $this->withToken($token)->patchJson('/api/v1/admin/fee-tiers/'.Str::uuid(), [
            'fee' => 1500,
        ])->assertNotFound()
            ->assertJsonPath('code', 'fee_tier_unavailable');
    }

    public function test_a_new_band_is_the_fee_charged_on_an_order(): void
    {
        $admin = $this->adminToken('+963944000040');
        $cityId = $this->withToken($admin)->postJson('/api/v1/admin/cities', [
            'name_ar' => 'دمشق',
        ])->assertCreated()->json('public_id');
        $this->withToken($admin)->postJson($this->tiersUrl($cityId), [
            'min_km' => 0,
            'max_km' => 1,
            'fee' => 1700,
        ])->assertCreated();

        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $city = City::query()->where('public_id', $cityId)->firstOrFail();
        $kitchen = Kitchen::query()->create([
            'owner_id' => User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Approved,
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
            'city_id' => $city->id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);

        $this->withToken($customerToken)->postJson('/api/v1/orders', [
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => [[
                'dish_id' => $dish->public_id,
                'quantity' => 1,
            ]],
        ])->assertCreated()
            ->assertJsonPath('delivery_fee', '1700.00');
    }

    private function adminToken(string $phone): string
    {
        $token = $this->tokenFor($phone);
        $admin = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create([
            'user_id' => $admin->id,
            'role' => AppRole::Admin,
        ]);

        return $token;
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function tiersUrl(string $cityId): string
    {
        return '/api/v1/admin/cities/'.$cityId.'/fee-tiers';
    }
}
