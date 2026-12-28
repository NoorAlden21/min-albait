<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Enums\NotificationType;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use App\Models\Device;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_listing_notifications_without_a_token(): void
    {
        $this->getJson('/api/v1/me/notifications')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_placing_an_order_notifies_the_cook_once_and_accept_notifies_the_customer(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();

        $publicId = $this->place($customerToken, $kitchen, $dish);

        $this->assertSame(1, Notification::query()->where('user_id', $cook->id)->count());
        $this->assertSame(NotificationType::OrderPlaced, Notification::query()->where('user_id', $cook->id)->firstOrFail()->type);

        $this->withToken($cookToken)->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'order.placed')
            ->assertJsonPath('data.0.data.order_id', $publicId)
            ->assertJsonPath('data.0.read_at', null);

        $this->open($kitchen);
        $this->fund($kitchen, '5000');

        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')
            ->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')
            ->assertOk();

        $this->assertSame(1, Notification::query()->where('user_id', $customer->id)->where('type', NotificationType::OrderAccepted)->count());

        $notification = Notification::query()->where('user_id', $customer->id)->firstOrFail();

        $this->withToken($customerToken)->postJson('/api/v1/me/notifications/'.$notification->public_id.'/read')
            ->assertOk()
            ->assertJsonPath('type', 'order.accepted');

        $this->assertNotNull($notification->fresh()->read_at);

        $this->withToken($cookToken)->postJson('/api/v1/me/notifications/'.$notification->public_id.'/read')
            ->assertNotFound()
            ->assertJsonPath('code', 'notification_not_found');
    }

    public function test_a_device_token_can_be_refreshed_and_logout_removes_it(): void
    {
        $token = $this->tokenFor('+963944000001');
        $user = User::query()->where('phone', '+963944000001')->firstOrFail();

        $this->withToken($token)->postJson('/api/v1/me/devices', [
            'fcm_token' => 'fcm-refresh',
            'platform' => 'android',
        ])->assertNoContent();

        $this->assertDatabaseHas('devices', [
            'user_id' => $user->id,
            'fcm_token' => 'fcm-refresh',
        ]);

        $this->withToken($token)->postJson('/api/v1/auth/logout', [
            'fcm_token' => 'fcm-refresh',
        ])->assertNoContent();

        $this->assertDatabaseMissing('devices', [
            'user_id' => $user->id,
            'fcm_token' => 'fcm-refresh',
        ]);
    }

    public function test_a_saved_device_receives_the_push_and_a_missing_credential_still_keeps_the_inbox(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test'], 200),
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/min-albait/messages/1'], 200),
        ]);

        $credentials = $this->credentialsFile();
        config(['services.firebase.credentials' => $credentials]);

        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        Device::query()->create([
            'user_id' => $cook->id,
            'fcm_token' => 'fcm-cook',
            'platform' => 'android',
        ]);

        $this->place($customerToken, $kitchen, $dish);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'fcm.googleapis.com')
            && $request['message']['token'] === 'fcm-cook');

        $this->assertSame(1, Notification::query()->where('user_id', $cook->id)->count());

        unlink($credentials);
    }

    /**
     * @return array{0: string, 1: string, 2: Kitchen, 3: Dish}
     */
    private function counter(): array
    {
        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $cookToken = $this->cookToken('+963944000020');
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        $kitchen = $this->kitchenFor($cook);
        DeliveryFeeTier::query()->create([
            'city_id' => $kitchen->city_id,
            'min_km' => 0,
            'max_km' => 8,
            'fee' => 1500,
        ]);
        $dish = Dish::query()->create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'كبة',
            'price' => '8000',
            'availability' => 'ready_now',
            'is_active' => true,
        ]);
        Address::query()->create([
            'user_id' => $customer->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);

        return [$customerToken, $cookToken, $kitchen, $dish];
    }

    private function credentialsFile(): string
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($key, $private);
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'firebase-test-'.Str::uuid().'.json';
        file_put_contents($path, json_encode([
            'project_id' => 'min-albait',
            'client_email' => 'firebase@example.com',
            'private_key' => $private,
        ], JSON_THROW_ON_ERROR));

        return $path;
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function cookToken(string $phone): string
    {
        $token = $this->tokenFor($phone);
        $user = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $user->id, 'role' => AppRole::Cook]);

        return $token;
    }

    private function kitchenFor(User $owner): Kitchen
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);

        return Kitchen::query()->create([
            'owner_id' => $owner->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Approved,
        ]);
    }

    private function place(string $token, Kitchen $kitchen, Dish $dish): string
    {
        return $this->withToken($token)->postJson('/api/v1/orders', [
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => [[
                'dish_id' => $dish->public_id,
                'quantity' => 1,
            ]],
        ])->assertCreated()->json('public_id');
    }

    private function fund(Kitchen $kitchen, string $amount): void
    {
        WalletTransaction::query()->create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::SignupBonus,
            'direction' => WalletTxDirection::Credit,
            'amount' => $amount,
        ]);
    }

    private function open(Kitchen $kitchen): void
    {
        $kitchen->forceFill(['is_open_now' => true])->save();
    }
}
