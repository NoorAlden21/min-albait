<?php

namespace App\Auth;

use App\Contracts\SmsSender;
use App\Enums\OtpPurpose;
use App\Exceptions\ApiException;
use App\Exceptions\OtpDeliveryException;
use App\Models\OtpChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class OtpBroker
{
    public function __construct(private SmsSender $sms) {}

    public function send(string $phone, string $ip, OtpPurpose $purpose = OtpPurpose::Login): void
    {
        $this->throttle($phone, $ip);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OtpChallenge::query()->create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => $this->hash($code),
            'attempts' => 0,
            'expires_at' => now()->addSeconds((int) config('otp.ttl_seconds')),
        ]);

        try {
            $this->sms->send($phone, $this->message($code));
        } catch (OtpDeliveryException $exception) {
            OtpChallenge::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose->value)
                ->latest('id')
                ->first()
                ?->delete();
            RateLimiter::clear('otp-gap:'.$phone);

            throw new ApiException($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    private function message(string $code): string
    {
        $templates = config('otp.templates');
        $template = $templates[array_rand($templates)];

        return str_replace('{code}', $code, $template);
    }

    public function verify(string $phone, string $code, OtpPurpose $purpose = OtpPurpose::Login): void
    {
        $failure = DB::transaction(function () use ($phone, $code, $purpose): ?ApiException {
            $challenge = OtpChallenge::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose->value)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($challenge === null || $challenge->consumed_at !== null) {
                return new ApiException(422, 'otp_invalid', 'رمز التحقق غير صحيح.');
            }

            if ($challenge->expires_at->isPast()) {
                return new ApiException(422, 'otp_expired', 'انتهت صلاحية رمز التحقق.');
            }

            if (! hash_equals($challenge->code_hash, $this->hash($code))) {
                $challenge->attempts++;

                if ($challenge->attempts >= (int) config('otp.max_attempts')) {
                    $challenge->consumed_at = now();
                    $challenge->save();

                    return new ApiException(422, 'otp_attempts_exceeded', 'استنفدت محاولات رمز التحقق.');
                }

                $challenge->save();

                return new ApiException(422, 'otp_invalid', 'رمز التحقق غير صحيح.');
            }

            $challenge->consumed_at = now();
            $challenge->save();

            return null;
        });

        if ($failure !== null) {
            throw $failure;
        }
    }

    private function throttle(string $phone, string $ip): void
    {
        $limits = [
            'otp-gap:'.$phone => [1, (int) config('otp.resend_seconds')],
            'otp-hour:'.$phone => [5, 3600],
            'otp-ip:'.$ip => [10, 3600],
        ];

        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ApiException(429, 'otp_rate_limited', 'محاولات كثيرة. انتظر قبل طلب رمز جديد.');
            }
        }

        foreach ($limits as $key => [$max, $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
