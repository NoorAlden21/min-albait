<?php

namespace Database\Seeders;

use App\Auth\GrantRole;
use App\Auth\SetAdminLogin;
use App\Enums\AppRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public const Phone = '+963944000000';

    public const Username = 'admin';

    public const Password = 'password';

    public function run(): void
    {
        $user = User::query()->firstOrCreate(
            ['phone' => self::Phone],
            [
                'name' => 'Admin',
                'locale' => 'ar',
                'phone_verified_at' => now(),
            ],
        );

        if (! $user->is_active) {
            $user->is_active = true;
            $user->save();
        }

        app(GrantRole::class)->grant(null, $user, AppRole::Admin);
        app(SetAdminLogin::class)->set($user, self::Username, self::Password);
    }
}
