<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Delivery;
use App\Models\Device;
use App\Models\District;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_409_and_keeps_the_user_when_an_order_is_open(): void
    {
        $phone = '+963944000001';
        $token = $this->tokenFor($phone);
        $customer = User::query()->where('phone', $phone)->firstOrFail();
        $this->orderFor($customer);

        $this->withToken($token)->deleteJson('/api/v1/me')
            ->assertConflict()
            ->assertJsonPath('code', 'account_busy')
            ->assertJsonPath('message', 'لا يمكن إغلاق الحساب أثناء طلب أو توصيل أو مطبخ نشط.');

        $this->assertNotNull(User::query()->find($customer->id));
        $this->assertTrue($customer->fresh()->is_active);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_returns_409_when_the_user_owns_a_pending_kitchen(): void
    {
        $phone = '+963944000001';
        $token = $this->tokenFor($phone);
        $owner = User::query()->where('phone', $phone)->firstOrFail();

        Kitchen::query()->create([
            'owner_id' => $owner->id,
            'district_id' => $this->district()->id,
            'name_ar' => 'مطبخ الاختبار',
            'latitude' => 33.5138000,
            'longitude' => 36.2765000,
        ]);

        $this->withToken($token)->deleteJson('/api/v1/me')
            ->assertConflict()
            ->assertJsonPath('code', 'account_busy');

        $this->assertNotNull(User::query()->find($owner->id));
    }

    public function test_returns_409_when_the_user_has_an_open_delivery(): void
    {
        $phone = '+963944000001';
        $token = $this->tokenFor($phone);
        $driverUser = User::query()->where('phone', $phone)->firstOrFail();
        $district = $this->district();
        $customer = User::factory()->create();
        $owner = User::factory()->create();
        $kitchen = Kitchen::query()->create([
            'owner_id' => $owner->id,
            'district_id' => $district->id,
            'name_ar' => 'مطبخ الاختبار',
            'latitude' => 33.5138000,
            'longitude' => 36.2765000,
        ]);
        $order = $this->orderFor($customer, $kitchen);
        Driver::query()->create([
            'user_id' => $driverUser->id,
            'city_id' => $district->city_id,
        ]);
        Delivery::query()->create([
            'order_id' => $order->id,
            'driver_id' => $driverUser->id,
            'status' => DeliveryStatus::Assigned,
            'driver_earning' => 1500,
        ]);

        $this->withToken($token)->deleteJson('/api/v1/me')
            ->assertConflict()
            ->assertJsonPath('code', 'account_busy');

        $this->assertNotNull(User::query()->find($driverUser->id));
    }

    public function test_soft_deletes_the_account_and_the_same_phone_can_register_again(): void
    {
        $phone = '+963944000001';
        $token = $this->tokenFor($phone);
        $user = User::query()->where('phone', $phone)->firstOrFail();
        Device::query()->create([
            'user_id' => $user->id,
            'fcm_token' => 'fcm-1',
            'platform' => 'android',
        ]);

        $this->withToken($token)->deleteJson('/api/v1/me')->assertNoContent();

        $closed = User::withTrashed()->find($user->id);

        $this->assertNotNull($closed);
        $this->assertNotNull($closed->deleted_at);
        $this->assertFalse($closed->is_active);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('devices', 0);

        $log = AuditLog::query()->where('action', 'account.deleted')->first();

        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->actor_id);
        $this->assertSame('users', $log->target_type);
        $this->assertSame($user->id, $log->target_id);
        $this->assertNull($log->new_values);
        $this->assertStringNotContainsString($phone, (string) json_encode($log->getAttributes()));

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        $this->travel(61)->seconds();

        $rejoined = $this->verifyCode($phone, $this->sendCode($phone))->assertOk();

        $this->assertNotSame($closed->public_id, $rejoined->json('user.public_id'));
        $this->assertSame(1, User::query()->where('phone', $phone)->count());
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function district(): District
    {
        $city = City::query()->create([
            'name_ar' => 'دمشق',
            'name_en' => 'Damascus',
            'is_active' => true,
        ]);

        return District::query()->create([
            'city_id' => $city->id,
            'name_ar' => 'المزة',
            'center_latitude' => 33.5138000,
            'center_longitude' => 36.2765000,
        ]);
    }

    private function orderFor(User $customer, ?Kitchen $kitchen = null): Order
    {
        $kitchen ??= Kitchen::query()->create([
            'owner_id' => User::factory()->create()->id,
            'district_id' => $this->district()->id,
            'name_ar' => 'مطبخ الاختبار',
            'latitude' => 33.5138000,
            'longitude' => 36.2765000,
        ]);

        return Order::query()->create([
            'client_request_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'kitchen_id' => $kitchen->id,
            'delivery_address_snapshot' => [
                'street_text' => 'مقابل المدرسة',
                'latitude' => 33.5200000,
                'longitude' => 36.2800000,
                'distance_source' => 'osrm',
            ],
            'order_type' => OrderType::ReadyNow,
            'payment_method' => PaymentMethod::Cod,
            'currency' => 'SYP',
            'subtotal' => 10000,
            'discount' => 0,
            'kitchen_payable' => 10000,
            'delivery_fee' => 1500,
            'total' => 11500,
            'commission_base' => 10000,
            'commission_bps' => 1800,
            'commission_amount' => 1800,
            'placed_at' => now(),
        ]);
    }
}
