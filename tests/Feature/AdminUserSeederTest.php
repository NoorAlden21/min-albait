<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Models\AdminCredential;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_creates_the_admin_login_and_a_second_seed_keeps_one_account(): void
    {
        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $user = User::query()->where('phone', AdminUserSeeder::Phone)->firstOrFail();
        $credential = AdminCredential::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertTrue($user->hasRole(AppRole::Admin));
        $this->assertSame(AdminUserSeeder::Username, $credential->username);
        $this->assertTrue(Hash::check(AdminUserSeeder::Password, $credential->password));
        $this->assertSame(1, User::query()->where('phone', AdminUserSeeder::Phone)->count());
        $this->assertSame(1, AdminCredential::query()->where('username', AdminUserSeeder::Username)->count());

        $this->postJson('/api/v1/admin/login', [
            'username' => 'admin',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('user.roles', ['customer', 'admin']);
    }
}
