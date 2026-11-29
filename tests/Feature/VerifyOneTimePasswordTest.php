<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class VerifyOneTimePasswordTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_creates_a_customer_and_returns_a_bearer_token(): void
    {
        $phone = '+963944000001';
        $code = $this->sendCode($phone);

        $response = $this->verifyCode($phone, $code, [
            'name' => 'نور',
            'device' => ['fcm_token' => 'fcm-1', 'platform' => 'android'],
        ])->assertOk();

        $user = User::query()->where('phone', $phone)->first();

        $response->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.phone', $phone)
            ->assertJsonPath('user.name', 'نور')
            ->assertJsonPath('user.locale', 'ar')
            ->assertJsonPath('user.roles', ['customer'])
            ->assertJsonMissingPath('user.id');

        $this->assertNotNull($user);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNotSame((string) $user->id, $response->json('user.public_id'));
        $this->assertSame(1, UserRole::query()->where('user_id', $user->id)->where('role', AppRole::Customer->value)->count());
        $this->assertDatabaseHas('devices', [
            'user_id' => $user->id,
            'fcm_token' => 'fcm-1',
            'platform' => 'android',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'android',
        ]);

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('phone', $phone);
    }

    public function test_logs_in_an_existing_phone_without_creating_a_second_user(): void
    {
        $user = User::factory()->unverified()->create([
            'phone' => '+963944000001',
            'name' => 'قديم',
        ]);
        $code = $this->sendCode('+963944000001');

        $response = $this->verifyCode('+963944000001', $code)->assertOk();

        $this->assertSame(1, User::query()->where('phone', '+963944000001')->count());
        $this->assertSame($user->public_id, $response->json('user.public_id'));
        $this->assertSame('قديم', $response->json('user.name'));
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_login_writes_the_name_and_locale_when_they_are_sent(): void
    {
        User::factory()->create([
            'phone' => '+963944000001',
            'name' => 'قديم',
            'locale' => 'ar',
        ]);
        $code = $this->sendCode('+963944000001');

        $this->verifyCode('+963944000001', $code, [
            'name' => 'جديد',
            'locale' => 'en',
        ])->assertOk()
            ->assertJsonPath('user.name', 'جديد')
            ->assertJsonPath('user.locale', 'en');
    }

    public function test_local_and_e164_forms_hit_the_same_user(): void
    {
        $created = $this->verifyCode('0944000001', $this->sendCode('0944000001'))->assertOk();

        $this->travel(61)->seconds();

        $loggedIn = $this->verifyCode('+963944000001', $this->sendCode('+963944000001'))->assertOk();

        $this->assertSame($created->json('user.public_id'), $loggedIn->json('user.public_id'));
        $this->assertSame(1, User::query()->where('phone', '+963944000001')->count());
    }

    public function test_returns_422_otp_invalid_for_a_wrong_code_and_creates_no_user(): void
    {
        $code = $this->sendCode('+963944000001');

        $this->verifyCode('+963944000001', $this->wrongCode($code))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'otp_invalid')
            ->assertJsonPath('message', 'رمز التحقق غير صحيح.');

        $this->assertSame(0, User::query()->count());
    }

    public function test_returns_422_otp_expired_after_five_minutes(): void
    {
        $code = $this->sendCode('+963944000001');

        $this->travel(6)->minutes();

        $this->verifyCode('+963944000001', $code)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'otp_expired')
            ->assertJsonPath('message', 'انتهت صلاحية رمز التحقق.');
    }

    public function test_returns_422_otp_attempts_exceeded_on_the_fifth_wrong_code(): void
    {
        $code = $this->sendCode('+963944000001');
        $wrong = $this->wrongCode($code);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->verifyCode('+963944000001', $wrong)
                ->assertUnprocessable()
                ->assertJsonPath('code', 'otp_invalid');
        }

        $this->verifyCode('+963944000001', $wrong)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'otp_attempts_exceeded')
            ->assertJsonPath('message', 'استنفدت محاولات رمز التحقق.');

        $this->verifyCode('+963944000001', $code)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'otp_invalid');

        $this->assertSame(0, User::query()->count());
    }

    public function test_returns_403_account_disabled_and_issues_no_token(): void
    {
        User::factory()->create([
            'phone' => '+963944000001',
            'is_active' => false,
        ]);
        $code = $this->sendCode('+963944000001');

        $this->verifyCode('+963944000001', $code)
            ->assertForbidden()
            ->assertJsonPath('code', 'account_disabled')
            ->assertJsonPath('message', 'هذا الحساب موقوف.')
            ->assertJsonMissingPath('token');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_returns_422_when_the_code_is_not_six_digits(): void
    {
        $this->postJson('/api/v1/auth/verify', [
            'phone' => '+963944000001',
            'code' => '12',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }
}
