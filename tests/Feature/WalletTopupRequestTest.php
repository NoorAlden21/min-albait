<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Enums\WalletTxKind;
use App\Models\City;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class WalletTopupRequestTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_requesting_a_topup_without_a_token(): void
    {
        $this->postJson('/api/v1/me/kitchen/topups', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_requests_a_topup(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => 'TR-1',
        ])->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_returns_409_when_the_kitchen_is_not_approved(): void
    {
        $token = $this->cookToken('+963944000020', KitchenStatus::Pending);

        $this->withToken($token)->getJson('/api/v1/me/kitchen/payment-methods')
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_approved');

        $this->withToken($token)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => 'TR-1',
        ])->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_approved')
            ->assertJsonPath('message', 'لا يمكن طلب التعبئة قبل اعتماد المطبخ.');
    }

    public function test_a_cook_requests_a_topup_and_an_admin_confirms_the_statement_amount_once(): void
    {
        $admin = $this->adminToken('+963944000040');
        $cook = $this->cookToken('+963944000020');
        $kitchen = User::query()->where('phone', '+963944000020')->firstOrFail()->kitchen;

        $method = $this->withToken($admin)->postJson('/api/v1/admin/payment-methods', [
            'code' => 'Sham_Cash',
            'name_ar' => 'شام كاش',
            'recipient_name' => 'من البيت',
            'account_code' => '0999000111',
            'instructions_ar' => 'حوّل إلى هذا الحساب ثم أرسل رقم العملية.',
            'logo_url' => 'https://cdn.example.com/sham.png',
            'qr_url' => 'https://cdn.example.com/sham-qr.png',
            'sort_order' => 1,
        ])->assertCreated()
            ->assertJsonPath('code', 'sham_cash')
            ->assertJsonPath('is_active', true);

        $this->withToken($cook)->getJson('/api/v1/me/kitchen/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'sham_cash')
            ->assertJsonPath('data.0.account_code', '0999000111')
            ->assertJsonMissingPath('data.0.is_active');

        $requested = $this->withToken($cook)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => ' TR-10482 ',
        ])->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('amount', null)
            ->assertJsonPath('reference', 'TR-10482')
            ->assertJsonPath('method_name_ar', 'شام كاش')
            ->assertJsonPath('balance', '0.00')
            ->assertJsonPath('rejection_reason', null);

        $this->assertSame('0.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);

        $this->withToken($cook)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => 'TR-10482',
        ])->assertConflict()
            ->assertJsonPath('code', 'topup_reference_taken');

        $this->withToken($admin)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/topups', [
            'amount' => 1000,
            'method' => 'sham_cash',
            'reference' => 'TR-10482',
        ])->assertConflict()
            ->assertJsonPath('code', 'topup_reference_taken');

        $this->withToken($admin)->postJson('/api/v1/admin/payment-methods', [
            'code' => 'bank',
            'name_ar' => 'حساب بنكي',
            'recipient_name' => 'من البيت',
            'account_code' => 'SY0001',
            'instructions_ar' => 'حوّل إلى الحساب البنكي.',
        ])->assertCreated();

        $this->withToken($cook)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'bank',
            'reference' => 'TR-10482',
        ])->assertCreated()
            ->assertJsonPath('status', 'pending');

        $publicId = $requested->json('public_id');

        $this->withToken($admin)->postJson('/api/v1/admin/topups/'.$publicId.'/confirm', [
            'amount' => 49000,
        ])->assertOk()
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('amount', '49000.00')
            ->assertJsonPath('balance', '49000.00')
            ->assertJsonPath('kitchen.public_id', $kitchen->public_id);

        $this->withToken($admin)->postJson('/api/v1/admin/topups/'.$publicId.'/confirm', [
            'amount' => 50000,
        ])->assertOk()
            ->assertJsonPath('amount', '49000.00')
            ->assertJsonPath('balance', '49000.00');

        $this->withToken($admin)->postJson('/api/v1/admin/topups/'.$publicId.'/reject', [
            'reason' => 'متأخر',
        ])->assertConflict()
            ->assertJsonPath('code', 'topup_not_pending');

        $this->assertSame(1, WalletTransaction::query()->where('kind', WalletTxKind::Topup)->count());

        $this->withToken($cook)->getJson('/api/v1/me/kitchen/wallet')
            ->assertOk()
            ->assertJsonPath('balance', '49000.00');

        $this->withToken($cook)->getJson('/api/v1/me/kitchen/topups/'.$publicId)
            ->assertOk()
            ->assertJsonPath('status', 'confirmed');

        $this->withToken($admin)->patchJson('/api/v1/admin/payment-methods/'.$method->json('public_id'), [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('is_active', false)
            ->assertJsonPath('code', 'sham_cash');

        $this->withToken($cook)->getJson('/api/v1/me/kitchen/payment-methods')
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->withToken($cook)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => 'TR-2',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'payment_method_unavailable');
    }

    public function test_a_rejected_request_can_be_sent_again_and_does_not_credit_the_wallet(): void
    {
        $admin = $this->adminToken('+963944000040');
        $cook = $this->cookToken('+963944000020');
        $other = $this->cookToken('+963944000021');
        $this->method($admin);

        $requested = $this->withToken($cook)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => 'TR-9',
        ])->assertCreated();

        $this->withToken($other)->getJson('/api/v1/me/kitchen/topups/'.$requested->json('public_id'))
            ->assertNotFound()
            ->assertJsonPath('code', 'topup_not_found');

        $this->withToken($other)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => 'TR-9',
        ])->assertConflict()
            ->assertJsonPath('code', 'topup_reference_taken');

        $this->withToken($admin)->postJson('/api/v1/admin/topups/'.$requested->json('public_id').'/reject', [
            'reason' => 'رقم العملية غير موجود.',
        ])->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('rejection_reason', 'رقم العملية غير موجود.')
            ->assertJsonPath('balance', '0.00');

        $this->withToken($admin)->postJson('/api/v1/admin/topups/'.$requested->json('public_id').'/reject', [
            'reason' => 'سبب آخر',
        ])->assertOk()
            ->assertJsonPath('rejection_reason', 'رقم العملية غير موجود.');

        $this->withToken($admin)->postJson('/api/v1/admin/topups/'.$requested->json('public_id').'/confirm', [
            'amount' => 1000,
        ])->assertConflict()
            ->assertJsonPath('code', 'topup_not_pending');

        $again = $this->withToken($cook)->postJson('/api/v1/me/kitchen/topups', [
            'method' => 'sham_cash',
            'reference' => 'TR-9',
        ])->assertCreated()
            ->assertJsonPath('status', 'pending');

        $this->withToken($admin)->getJson('/api/v1/admin/topups')
            ->assertOk()
            ->assertJsonPath('data.0.public_id', $again->json('public_id'))
            ->assertJsonPath('data.0.kitchen.name_ar', 'مطبخ نور');

        $this->assertSame('0.00', KitchenWallet::query()->findOrFail(
            User::query()->where('phone', '+963944000020')->firstOrFail()->kitchen->id,
        )->balance);
    }

    public function test_a_direct_admin_credit_still_confirms_immediately(): void
    {
        $admin = $this->adminToken('+963944000040');
        $cook = $this->cookToken('+963944000020');
        $kitchen = User::query()->where('phone', '+963944000020')->firstOrFail()->kitchen;

        $this->withToken($admin)->postJson('/api/v1/admin/kitchens/'.$kitchen->public_id.'/topups', [
            'amount' => 5000,
            'method' => 'cash',
            'reference' => 'REC-1',
        ])->assertCreated()
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('balance', '5000.00');

        $this->withToken($cook)->getJson('/api/v1/me/kitchen/topups')
            ->assertOk()
            ->assertJsonPath('data.0.reference', 'REC-1')
            ->assertJsonPath('data.0.method_name_ar', null);
    }

    private function method(string $admin): void
    {
        $this->withToken($admin)->postJson('/api/v1/admin/payment-methods', [
            'code' => 'sham_cash',
            'name_ar' => 'شام كاش',
            'recipient_name' => 'من البيت',
            'account_code' => '0999000111',
            'instructions_ar' => 'حوّل ثم أرسل رقم العملية.',
        ])->assertCreated();
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function adminToken(string $phone): string
    {
        $token = $this->tokenFor($phone);
        $admin = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $admin->id, 'role' => AppRole::Admin]);

        return $token;
    }

    private function cookToken(string $phone, KitchenStatus $status = KitchenStatus::Approved): string
    {
        $token = $this->tokenFor($phone);
        $cook = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create(['user_id' => $cook->id, 'role' => AppRole::Cook]);
        $city = City::query()->create(['name_ar' => 'دمشق '.Str::uuid(), 'is_active' => true]);
        Kitchen::query()->create([
            'owner_id' => $cook->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => $status,
        ]);

        return $token;
    }
}
