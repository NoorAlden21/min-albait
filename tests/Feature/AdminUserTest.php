<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Models\City;
use App\Models\Kitchen;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_listing_users_without_a_token(): void
    {
        $this->getJson('/api/v1/admin/users')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_lists_users(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->getJson('/api/v1/admin/users')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_lists_users_and_filters_by_role_phone_and_active_flag(): void
    {
        [$token] = $this->admin('+963944000010');
        $cook = User::factory()->create([
            'phone' => '+963944000021',
            'name' => 'طباخة',
        ]);
        UserRole::query()->create([
            'user_id' => $cook->id,
            'role' => AppRole::Cook,
        ]);
        $banned = User::factory()->create([
            'phone' => '+963944000022',
            'name' => 'موقوف',
            'is_active' => false,
        ]);

        $this->withToken($token)->getJson('/api/v1/admin/users?role=cook')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $cook->public_id)
            ->assertJsonPath('data.0.roles', ['customer', 'cook'])
            ->assertJsonPath('data.0.is_active', true);

        $this->withToken($token)->getJson('/api/v1/admin/users?phone=0944000021')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $cook->public_id);

        $this->withToken($token)->getJson('/api/v1/admin/users?is_active=0')
            ->assertOk()
            ->assertJsonPath('data.0.public_id', $banned->public_id)
            ->assertJsonPath('data.0.is_active', false);
    }

    public function test_shows_one_user_with_the_kitchen_when_the_account_owns_one(): void
    {
        [$token] = $this->admin('+963944000010');
        $owner = User::factory()->create(['name' => 'نور']);
        $city = City::query()->create([
            'name_ar' => 'دمشق',
            'is_active' => true,
        ]);
        $kitchen = Kitchen::query()->create([
            'owner_id' => $owner->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Pending,
        ]);

        $this->withToken($token)->getJson('/api/v1/admin/users/'.$owner->public_id)
            ->assertOk()
            ->assertJsonPath('public_id', $owner->public_id)
            ->assertJsonPath('kitchen.public_id', $kitchen->public_id)
            ->assertJsonPath('kitchen.status', 'pending');
    }

    public function test_returns_404_when_the_user_public_id_is_unknown(): void
    {
        [$token] = $this->admin('+963944000010');

        $this->withToken($token)->getJson('/api/v1/admin/users/00000000-0000-4000-8000-000000000000')
            ->assertNotFound()
            ->assertJsonPath('code', 'user_not_found')
            ->assertJsonPath('message', 'المستخدم غير موجود.');
    }

    public function test_returns_422_phone_invalid_when_the_phone_filter_cannot_be_normalized(): void
    {
        [$token] = $this->admin('+963944000010');

        $this->withToken($token)->getJson('/api/v1/admin/users?phone=12')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'phone_invalid')
            ->assertJsonPath('message', 'رقم الهاتف غير صالح.');
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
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
}
