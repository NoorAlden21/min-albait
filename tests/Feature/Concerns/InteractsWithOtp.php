<?php

namespace Tests\Feature\Concerns;

use App\Contracts\SmsSender;
use Illuminate\Testing\TestResponse;
use Tests\Fakes\RecordingSmsSender;

trait InteractsWithOtp
{
    protected RecordingSmsSender $sms;

    protected function bindSms(): RecordingSmsSender
    {
        if (! isset($this->sms)) {
            $this->sms = new RecordingSmsSender;
            $this->app->instance(SmsSender::class, $this->sms);
        }

        return $this->sms;
    }

    protected function sendCode(string $phone): string
    {
        $this->bindSms();

        $this->postJson('/api/v1/auth/otp', ['phone' => $phone])->assertAccepted();

        return $this->sms->latestCode();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function verifyCode(string $phone, string $code, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/verify', array_merge([
            'phone' => $phone,
            'code' => $code,
        ], $extra));
    }

    protected function wrongCode(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }
}
