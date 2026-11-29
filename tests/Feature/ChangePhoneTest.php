<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class ChangePhoneTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_changes_the_phone_and_keeps_the_same_public_id(): void
    {
        $token = $this->tokenFor('+963944000001');
        $user = User::query()->where('phone', '+963944000001')->firstOrFail();
        $this->travel(61)->seconds();
        $this->confirmCurrent($token);

        $this->withToken($token)->postJson('/api/v1/me/phone', [
            'phone' => '0944000002',
        ])->assertAccepted();

        $this->withToken($token)->postJson('/api/v1/me/phone/verify', [
            'phone' => '+963944000002',
            'code' => $this->sms->latestCode(),
        ])->assertOk()
            ->assertJsonPath('public_id', $user->public_id)
            ->assertJsonPath('phone', '+963944000002');

        $this->assertSame('+963944000002', $user->fresh()->phone);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'phone.changed',
            'actor_id' => $user->id,
            'target_id' => $user->id,
        ]);
    }

    public function test_returns_409_phone_taken_when_another_live_account_has_the_number(): void
    {
        $token = $this->tokenFor('+963944000001');
        User::factory()->create(['phone' => '+963944000002']);
        $this->travel(61)->seconds();
        $this->confirmCurrent($token);

        $this->withToken($token)->postJson('/api/v1/me/phone', [
            'phone' => '+963944000002',
        ])->assertConflict()
            ->assertJsonPath('code', 'phone_taken')
            ->assertJsonPath('message', 'هذا الرقم مستخدم.');

        $this->assertNotNull(User::query()->where('phone', '+963944000001')->first());
    }

    public function test_returns_403_phone_change_locked_before_the_current_phone_is_confirmed(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/me/phone', [
            'phone' => '+963944000002',
        ])->assertForbidden()
            ->assertJsonPath('code', 'phone_change_locked')
            ->assertJsonPath('message', 'أكد رقمك الحالي أولاً.');
    }

    public function test_returns_422_phone_unchanged_for_the_current_number(): void
    {
        $token = $this->tokenFor('+963944000001');
        $this->travel(61)->seconds();
        $this->confirmCurrent($token);

        $this->withToken($token)->postJson('/api/v1/me/phone', [
            'phone' => '0944000001',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'phone_unchanged')
            ->assertJsonPath('message', 'هذا هو رقمك الحالي.');
    }

    public function test_returns_403_when_the_confirmation_window_has_expired(): void
    {
        $token = $this->tokenFor('+963944000001');
        $this->travel(61)->seconds();
        $this->confirmCurrent($token);
        $this->travel(11)->minutes();

        $this->withToken($token)->postJson('/api/v1/me/phone', [
            'phone' => '+963944000002',
        ])->assertForbidden()
            ->assertJsonPath('code', 'phone_change_locked');
    }

    public function test_a_phone_change_code_cannot_be_used_to_log_in(): void
    {
        $token = $this->tokenFor('+963944000001');
        $this->travel(61)->seconds();

        $this->withToken($token)->postJson('/api/v1/me/phone/current')->assertAccepted();
        $currentCode = $this->sms->latestCode();

        $this->postJson('/api/v1/auth/verify', [
            'phone' => '+963944000001',
            'code' => $currentCode,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'otp_invalid');

        $this->withToken($token)->postJson('/api/v1/me/phone/current/verify', [
            'code' => $currentCode,
        ])->assertOk()
            ->assertJsonPath('message', 'تم تأكيد رقمك الحالي.');
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function confirmCurrent(string $token): void
    {
        $this->bindSms();
        $this->withToken($token)->postJson('/api/v1/me/phone/current')->assertAccepted();
        $this->withToken($token)->postJson('/api/v1/me/phone/current/verify', [
            'code' => $this->sms->latestCode(),
        ])->assertOk();
    }
}
