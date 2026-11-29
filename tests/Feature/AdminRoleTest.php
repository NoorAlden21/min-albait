<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class AdminRoleTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_403_when_a_customer_grants_a_role(): void
    {
        $token = $this->tokenFor('+963944000001');
        $target = User::factory()->create();

        $this->withToken($token)->postJson($this->rolesUrl($target), [
            'role' => 'cook',
        ])->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_grants_a_role_once_and_revoke_is_idempotent(): void
    {
        [$token, $admin] = $this->admin('+963944000010');
        $target = User::factory()->create();

        $this->withToken($token)->postJson($this->rolesUrl($target), [
            'role' => 'cook',
        ])->assertOk()
            ->assertJsonPath('roles', ['customer', 'cook']);

        $this->withToken($token)->postJson($this->rolesUrl($target), [
            'role' => 'cook',
        ])->assertOk();

        $this->assertSame(1, UserRole::query()->where('user_id', $target->id)->where('role', AppRole::Cook->value)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'role.granted')->where('actor_id', $admin->id)->count());

        $this->withToken($token)->deleteJson($this->rolesUrl($target).'/cook')
            ->assertOk()
            ->assertJsonPath('roles', ['customer']);

        $this->withToken($token)->deleteJson($this->rolesUrl($target).'/cook')->assertOk();

        $this->assertSame(0, UserRole::query()->where('user_id', $target->id)->where('role', AppRole::Cook->value)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'role.revoked')->count());
    }

    public function test_returns_422_role_invalid_when_revoking_customer(): void
    {
        [$token] = $this->admin('+963944000010');
        $target = User::factory()->create();

        $this->withToken($token)->deleteJson($this->rolesUrl($target).'/customer')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'role_invalid')
            ->assertJsonPath('message', 'لا يمكن منح هذا الدور.');

        $this->assertTrue($target->fresh()->hasRole(AppRole::Customer));
    }

    public function test_returns_409_last_admin_when_the_only_admin_revokes_themselves(): void
    {
        [$token, $admin] = $this->admin('+963944000010');

        $this->withToken($token)->deleteJson($this->rolesUrl($admin).'/admin')
            ->assertConflict()
            ->assertJsonPath('code', 'last_admin')
            ->assertJsonPath('message', 'لا يمكن إزالة آخر مشرف.');

        $this->assertTrue($admin->fresh()->hasRole(AppRole::Admin));
    }

    public function test_an_admin_can_revoke_their_own_admin_role_when_another_admin_exists(): void
    {
        [$token, $admin] = $this->admin('+963944000010');
        $second = User::factory()->create();
        UserRole::query()->create([
            'user_id' => $second->id,
            'role' => AppRole::Admin,
        ]);

        $this->withToken($token)->deleteJson($this->rolesUrl($admin).'/admin')
            ->assertOk()
            ->assertJsonPath('roles', ['customer']);

        $this->assertFalse($admin->fresh()->hasRole(AppRole::Admin));
        $this->withToken($token)->postJson($this->rolesUrl($second), [
            'role' => 'driver',
        ])->assertForbidden();
    }

    public function test_returns_404_user_not_found_for_an_unknown_public_id(): void
    {
        [$token] = $this->admin('+963944000010');

        $this->withToken($token)->postJson('/api/v1/admin/users/00000000-0000-4000-8000-000000000000/roles', [
            'role' => 'support',
        ])->assertNotFound()
            ->assertJsonPath('code', 'user_not_found')
            ->assertJsonPath('message', 'المستخدم غير موجود.');
    }

    public function test_returns_403_account_disabled_when_the_target_is_banned(): void
    {
        [$token] = $this->admin('+963944000010');
        $target = User::factory()->create(['is_active' => false]);

        $this->withToken($token)->postJson($this->rolesUrl($target), [
            'role' => 'driver',
        ])->assertForbidden()
            ->assertJsonPath('code', 'account_disabled');
    }

    public function test_artisan_grants_admin_to_an_existing_phone(): void
    {
        $user = User::factory()->create(['phone' => '+963944000003']);

        $this->artisan('user:grant-role', [
            'phone' => '0944000003',
            'role' => 'admin',
        ])->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole(AppRole::Admin));

        $this->artisan('user:grant-role', [
            'phone' => '+963944000003',
            'role' => 'customer',
        ])->assertFailed();

        $this->artisan('user:grant-role', [
            'phone' => '+963900000000',
            'role' => 'admin',
        ])->assertFailed();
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

    private function rolesUrl(User $user): string
    {
        return '/api/v1/admin/users/'.$user->public_id.'/roles';
    }
}
