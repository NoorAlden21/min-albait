<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EvolutionOtpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sms.driver' => 'evolution',
            'evolution.base_url' => 'https://evo.test',
            'evolution.api_key' => 'secret',
            'evolution.instance' => 'noor',
            'evolution.fallback' => 'backup, noor',
            'evolution.timeout' => 30,
        ]);
        $this->app->forgetInstance(SmsSender::class);
        Http::preventStrayRequests();
    }

    public function test_sends_the_code_to_evolution_without_a_plus(): void
    {
        Http::fake([
            'https://evo.test/message/sendText/noor' => Http::response(['ok' => true], 201),
        ]);

        $this->postJson('/api/v1/auth/otp', ['phone' => '٠٩٤٤٠٠٠٠٠١'])->assertAccepted();

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://evo.test/message/sendText/noor'
                && $request->hasHeader('apikey', 'secret')
                && $request['number'] === '963944000001'
                && preg_match('/\d{6}$/', (string) $request['text']) === 1;
        });
    }

    public function test_tries_the_fallback_instance_when_the_primary_is_not_2xx(): void
    {
        Http::fake([
            'https://evo.test/message/sendText/noor' => Http::response('down', 500),
            'https://evo.test/message/sendText/backup' => Http::response(['ok' => true], 200),
        ]);

        $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000001'])->assertAccepted();

        Http::assertSentCount(2);
    }

    public function test_returns_503_otp_unavailable_when_evolution_is_not_configured(): void
    {
        config(['evolution.api_key' => '']);
        Http::fake();

        $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000001'])
            ->assertServiceUnavailable()
            ->assertJsonPath('code', 'otp_unavailable')
            ->assertJsonPath('message', 'خدمة التحقق غير متاحة.');

        Http::assertNothingSent();
        $this->assertDatabaseCount('otp_challenges', 0);
    }

    public function test_returns_502_otp_send_failed_when_every_instance_fails(): void
    {
        Http::fake(function () {
            throw new ConnectionException('timed out');
        });

        $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000001'])
            ->assertStatus(502)
            ->assertJsonPath('code', 'otp_send_failed')
            ->assertJsonPath('message', 'تعذر إرسال رمز التحقق.');

        $this->assertDatabaseCount('otp_challenges', 0);

        $this->postJson('/api/v1/auth/otp', ['phone' => '+963944000001'])
            ->assertStatus(502);
    }
}
