<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_403_until_the_admin_role_is_granted_on_the_same_token(): void
    {
        Route::middleware(['auth:sanctum', 'active', 'role:admin'])->get('/api/v1/admin-probe', function () {
            return response()->json(['ok' => true]);
        });

        $token = $this->verifyCode('+963944000010', $this->sendCode('+963944000010'))
            ->assertOk()
            ->json('token');

        $this->withToken($token)->getJson('/api/v1/admin-probe')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden')
            ->assertJsonPath('message', 'لا تملك الصلاحية لهذا الإجراء.');

        $user = User::query()->where('phone', '+963944000010')->firstOrFail();

        UserRole::query()->create([
            'user_id' => $user->id,
            'role' => AppRole::Admin,
        ]);

        $this->withToken($token)->getJson('/api/v1/admin-probe')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }
}
