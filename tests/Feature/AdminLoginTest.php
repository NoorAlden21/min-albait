<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Models\AdminCredential;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_logs_in_with_username_and_password_and_can_call_an_admin_route(): void
    {
        $admin = $this->adminWithLogin('noura', 'secret-pass');

        $login = $this->postJson('/api/v1/admin/login', [
            'username' => 'Noura',
            'password' => 'secret-pass',
        ])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.public_id', $admin->public_id)
            ->assertJsonPath('user.roles', ['customer', 'admin']);

        $this->assertIsString($login->json('token'));
        $this->assertNotSame('', $login->json('token'));

        $this->withToken($login->json('token'))->getJson('/api/v1/admin/users')
            ->assertOk();
    }

    public function test_returns_422_login_invalid_when_the_password_is_wrong(): void
    {
        $this->adminWithLogin('noura', 'secret-pass');

        $this->postJson('/api/v1/admin/login', [
            'username' => 'noura',
            'password' => 'wrong-pass',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'login_invalid')
            ->assertJsonPath('message', 'اسم المستخدم أو كلمة المرور غير صحيحة.');
    }

    public function test_returns_422_login_invalid_when_the_username_is_unknown(): void
    {
        $this->postJson('/api/v1/admin/login', [
            'username' => 'missing',
            'password' => 'secret-pass',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'login_invalid')
            ->assertJsonPath('message', 'اسم المستخدم أو كلمة المرور غير صحيحة.');
    }

    public function test_returns_422_when_username_or_password_is_missing(): void
    {
        $this->postJson('/api/v1/admin/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'password']);
    }

    public function test_returns_403_when_the_admin_account_is_banned(): void
    {
        $admin = $this->adminWithLogin('noura', 'secret-pass');
        $admin->forceFill(['is_active' => false])->save();

        $this->postJson('/api/v1/admin/login', [
            'username' => 'noura',
            'password' => 'secret-pass',
        ])->assertForbidden()
            ->assertJsonPath('code', 'account_disabled')
            ->assertJsonPath('message', 'هذا الحساب موقوف.');
    }

    public function test_returns_422_login_invalid_when_the_admin_role_was_removed(): void
    {
        $admin = $this->adminWithLogin('noura', 'secret-pass');
        UserRole::query()->where('user_id', $admin->id)->where('role', AppRole::Admin)->delete();

        $this->postJson('/api/v1/admin/login', [
            'username' => 'noura',
            'password' => 'secret-pass',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'login_invalid');
    }

    public function test_returns_429_after_five_failed_logins(): void
    {
        $this->adminWithLogin('noura', 'secret-pass');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/admin/login', [
                'username' => 'noura',
                'password' => 'wrong-pass',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/admin/login', [
            'username' => 'noura',
            'password' => 'secret-pass',
        ])->assertStatus(429)
            ->assertJsonPath('code', 'login_rate_limited')
            ->assertJsonPath('message', 'محاولات كثيرة. انتظر قبل المحاولة مرة أخرى.');
    }

    public function test_artisan_sets_admin_login_and_refuses_a_customer(): void
    {
        $admin = User::factory()->create(['phone' => '+963944000010']);
        UserRole::query()->create([
            'user_id' => $admin->id,
            'role' => AppRole::Admin,
        ]);
        $customer = User::factory()->create(['phone' => '+963944000011']);

        $this->artisan('admin:set-login', [
            'phone' => '0944000010',
            'username' => 'noura',
            '--password' => 'secret-pass',
        ])->assertSuccessful();

        $credential = AdminCredential::query()->where('user_id', $admin->id)->firstOrFail();
        $this->assertSame('noura', $credential->username);
        $this->assertTrue(Hash::check('secret-pass', $credential->password));

        $this->artisan('admin:set-login', [
            'phone' => '0944000011',
            'username' => 'customer',
            '--password' => 'secret-pass',
        ])->assertFailed();

        $this->assertNull(AdminCredential::query()->where('user_id', $customer->id)->first());
    }

    private function adminWithLogin(string $username, string $password): User
    {
        $admin = User::factory()->create();
        UserRole::query()->create([
            'user_id' => $admin->id,
            'role' => AppRole::Admin,
        ]);
        AdminCredential::query()->create([
            'user_id' => $admin->id,
            'username' => $username,
            'password' => $password,
        ]);

        return $admin;
    }
}
