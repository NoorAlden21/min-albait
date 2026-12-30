<?php

namespace App\Auth;

use App\Enums\AppRole;
use App\Exceptions\ApiException;
use App\Models\AdminCredential;
use App\Models\User;
use Illuminate\Support\Str;

class SetAdminLogin
{
    public function set(User $user, string $username, string $password): AdminCredential
    {
        if (! $user->is_active) {
            throw new ApiException(403, 'account_disabled', 'هذا الحساب موقوف.');
        }

        if (! $user->hasRole(AppRole::Admin)) {
            throw new ApiException(403, 'role_forbidden', 'لا تملك الصلاحية لهذا الإجراء.');
        }

        $username = Str::lower(trim($username));

        if (preg_match('/^[a-z0-9_]{3,40}$/', $username) !== 1) {
            throw new ApiException(422, 'username_invalid', 'اسم المستخدم غير صالح.');
        }

        if (strlen($password) < 8 || strlen($password) > 72) {
            throw new ApiException(422, 'password_invalid', 'كلمة المرور غير صالحة.');
        }

        $taken = AdminCredential::query()
            ->where('username', $username)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($taken) {
            throw new ApiException(409, 'username_taken', 'اسم المستخدم مستخدم.');
        }

        return AdminCredential::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'username' => $username,
                'password' => $password,
            ],
        );
    }
}
