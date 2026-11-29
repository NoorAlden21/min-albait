<?php

namespace App\Auth;

use App\Enums\OtpPurpose;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ChangePhone
{
    public function __construct(private OtpBroker $otp) {}

    public function sendCurrent(User $user, string $ip): void
    {
        $this->otp->send($user->phone, $ip, OtpPurpose::PhoneCurrent);
    }

    public function verifyCurrent(User $user, string $code): void
    {
        $this->otp->verify($user->phone, $code, OtpPurpose::PhoneCurrent);
        Cache::put($this->key($user), true, now()->addSeconds((int) config('otp.phone_change_window_seconds')));
    }

    public function sendNew(User $user, string $phone, string $ip): void
    {
        $this->assertUnlocked($user);
        $this->assertDifferent($user, $phone);
        $this->assertAvailable($user, $phone);
        $this->otp->send($phone, $ip, OtpPurpose::PhoneNew);
    }

    public function verifyNew(User $user, string $phone, string $code): User
    {
        $this->assertUnlocked($user);
        $this->assertDifferent($user, $phone);
        $this->otp->verify($phone, $code, OtpPurpose::PhoneNew);

        try {
            $updated = DB::transaction(function () use ($user, $phone): User {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->assertAvailable($locked, $phone);
                $locked->phone = $phone;
                $locked->phone_verified_at = now();
                $locked->save();

                AuditLog::query()->create([
                    'actor_id' => $locked->id,
                    'action' => 'phone.changed',
                    'target_type' => 'users',
                    'target_id' => $locked->id,
                ]);

                return $locked;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw new ApiException(409, 'phone_taken', 'هذا الرقم مستخدم.');
            }

            throw $exception;
        }

        Cache::forget($this->key($updated));

        return $updated;
    }

    private function assertUnlocked(User $user): void
    {
        if (Cache::get($this->key($user)) !== true) {
            throw new ApiException(403, 'phone_change_locked', 'أكد رقمك الحالي أولاً.');
        }
    }

    private function assertDifferent(User $user, string $phone): void
    {
        if ($phone === $user->phone) {
            throw new ApiException(422, 'phone_unchanged', 'هذا هو رقمك الحالي.');
        }
    }

    private function assertAvailable(User $user, string $phone): void
    {
        $taken = User::query()
            ->where('phone', $phone)
            ->whereKeyNot($user->id)
            ->exists();

        if ($taken) {
            throw new ApiException(409, 'phone_taken', 'هذا الرقم مستخدم.');
        }
    }

    private function key(User $user): string
    {
        return 'phone-change:'.$user->id;
    }
}
