<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class AccountSessionTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_no_token_is_provided(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated')
            ->assertJsonPath('message', 'غير مصرح.');
    }

    public function test_patch_updates_name_and_locale_and_ignores_phone_and_is_active(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->patchJson('/api/v1/me', [
            'name' => 'نور',
            'locale' => 'en',
            'phone' => '+963900000000',
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('name', 'نور')
            ->assertJsonPath('locale', 'en')
            ->assertJsonPath('phone', '+963944000001');

        $user = User::query()->where('phone', '+963944000001')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);
        $this->assertSame('نور', $user->name);
    }

    public function test_logout_makes_the_same_bearer_return_401(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_logout_all_revokes_every_token(): void
    {
        $phone = '+963944000001';
        $first = $this->tokenFor($phone);

        $this->travel(61)->seconds();

        $second = $this->tokenFor($phone);

        $this->withToken($first)->postJson('/api/v1/auth/logout-all')->assertNoContent();

        $this->withToken($first)->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken($second)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_returns_401_and_deletes_the_token_when_the_user_is_banned(): void
    {
        $token = $this->tokenFor('+963944000001');
        $user = User::query()->where('phone', '+963944000001')->firstOrFail();
        $user->forceFill(['is_active' => false])->save();

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_returns_401_when_a_soft_deleted_user_still_has_a_token_row(): void
    {
        $token = $this->tokenFor('+963944000001');
        $user = User::query()->where('phone', '+963944000001')->firstOrFail();
        Device::query()->create([
            'user_id' => $user->id,
            'fcm_token' => 'fcm-1',
            'platform' => 'android',
        ]);

        $user->delete();

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    private function tokenFor(string $phone): string
    {
        $response = $this->verifyCode($phone, $this->sendCode($phone))->assertOk();

        return $response->json('token');
    }
}
