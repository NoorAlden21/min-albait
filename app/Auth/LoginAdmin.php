<?php

namespace App\Auth;

use App\Enums\AppRole;
use App\Exceptions\ApiException;
use App\Models\AdminCredential;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginAdmin
{
    public function attempt(string $username, string $password, string $ip): User
    {
        $username = Str::lower(trim($username));
        $key = 'admin-login:'.$username.'|'.$ip;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new ApiException(429, 'login_rate_limited', 'محاولات كثيرة. انتظر قبل المحاولة مرة أخرى.');
        }

        $credential = AdminCredential::query()
            ->where('username', $username)
            ->with('user.roleAssignments')
            ->first();

        $hash = $credential === null ? Hash::make('admin-login-dummy') : $credential->password;

        if ($credential === null || ! Hash::check($password, $hash)) {
            RateLimiter::hit($key, 900);

            throw new ApiException(422, 'login_invalid', 'اسم المستخدم أو كلمة المرور غير صحيحة.');
        }

        $user = $credential->user;

        if (! $user instanceof User || ! $user->hasRole(AppRole::Admin)) {
            RateLimiter::hit($key, 900);

            throw new ApiException(422, 'login_invalid', 'اسم المستخدم أو كلمة المرور غير صحيحة.');
        }

        if (! $user->is_active) {
            throw new ApiException(403, 'account_disabled', 'هذا الحساب موقوف.');
        }

        RateLimiter::clear($key);

        return $user;
    }
}
