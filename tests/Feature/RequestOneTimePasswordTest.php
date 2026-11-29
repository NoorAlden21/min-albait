<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class RequestOneTimePasswordTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_202_with_the_same_body_for_a_new_and_a_known_phone(): void
    {
        User::factory()->create(['phone' => '+963944000002']);

        $known = $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000002']);
        $fresh = $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000001']);

        $known->assertAccepted()->assertExactJson([
            'message' => 'إذا كان الرقم يستطيع استقبال الرسائل، أرسلنا رمز التحقق.',
        ]);
        $fresh->assertAccepted()->assertExactJson($known->json());
    }

    public function test_returns_429_when_the_same_phone_requests_a_code_inside_60_seconds(): void
    {
        $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000001'])->assertAccepted();

        $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000001'])
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'otp_rate_limited')
            ->assertJsonPath('message', 'محاولات كثيرة. انتظر قبل طلب رمز جديد.');

        $this->assertDatabaseCount('otp_challenges', 1);
    }

    public function test_returns_422_phone_invalid_for_a_number_that_cannot_be_normalized(): void
    {
        $this->postJson('/api/v1/auth/otp', ['phone' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'phone_invalid')
            ->assertJsonPath('message', 'رقم الهاتف غير صالح.');

        $this->assertDatabaseCount('otp_challenges', 0);
    }

    public function test_returns_422_when_the_phone_is_missing(): void
    {
        $this->postJson('/api/v1/auth/otp', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);
    }
}
