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
use App\Models\Dish;
use App\Models\Dispute;
use App\Models\Kitchen;
use App\Models\KitchenWallet;
use App\Models\Notification;
use App\Models\ReportCategory;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_listing_report_categories_without_a_token(): void
    {
        $this->getJson('/api/v1/report-categories')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_admin_creates_a_category_and_the_customer_sees_only_active_ones(): void
    {
        $adminToken = $this->adminToken();
        $customerToken = $this->tokenFor('+963944000001');

        $created = $this->withToken($adminToken)->postJson('/api/v1/admin/report-categories', [
            'name_ar' => 'الطلب لم يصل',
            'sort_order' => 1,
        ])->assertCreated()
            ->assertJsonPath('name_ar', 'الطلب لم يصل')
            ->assertJsonPath('is_active', true);

        $this->withToken($adminToken)->postJson('/api/v1/admin/report-categories', [
            'name_ar' => 'طعام بارد',
            'is_active' => false,
        ])->assertCreated();

        $this->withToken($customerToken)->getJson('/api/v1/report-categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $created->json('public_id'))
            ->assertJsonMissingPath('data.0.is_active');

        $this->withToken($adminToken)->getJson('/api/v1/admin/report-categories')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_returns_403_when_a_customer_creates_a_report_category(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/admin/report-categories', [
            'name_ar' => 'الطلب لم يصل',
        ])->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_customer_opens_a_report_on_an_accepted_order_and_admin_is_notified(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $admin = $this->adminUser();
        $category = $this->category();
        $publicId = $this->accepted($customerToken, $cookToken, $kitchen, $dish);

        $created = $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
            'description' => 'المطبخ قبل الطلب ثم توقف',
        ])->assertCreated()
            ->assertJsonPath('status', 'open')
            ->assertJsonPath('category', 'الطلب لم يصل')
            ->assertJsonPath('refund_amount', '0.00');

        $this->assertSame(1, Dispute::query()->count());
        $this->assertSame('10000.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);

        $this->withToken($customerToken)->getJson('/api/v1/me/orders/'.$publicId)
            ->assertOk()
            ->assertJsonPath('report.public_id', $created->json('public_id'))
            ->assertJsonPath('report.status', 'open');

        $this->assertSame(1, Notification::query()
            ->where('user_id', $admin->id)
            ->where('type', NotificationType::ReportOpened)
            ->count());
    }

    public function test_returns_409_when_reporting_a_placed_order(): void
    {
        [$customerToken, , $kitchen, $dish] = $this->counter();
        $category = $this->category();
        $publicId = $this->place($customerToken, $kitchen, $dish);

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
        ])->assertConflict()
            ->assertJsonPath('code', 'order_not_reportable')
            ->assertJsonPath('message', 'لا يمكن الإبلاغ عن هذا الطلب في هذه الحالة.');
    }

    public function test_returns_404_when_reporting_another_customers_order(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $category = $this->category();
        $publicId = $this->accepted($customerToken, $cookToken, $kitchen, $dish);
        $otherToken = $this->tokenFor('+963944000099');

        $this->withToken($otherToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
        ])->assertNotFound()
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_returns_409_when_the_order_already_has_an_open_report(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $category = $this->category();
        $publicId = $this->accepted($customerToken, $cookToken, $kitchen, $dish);

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
        ])->assertCreated();

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
            'description' => 'مرة ثانية',
        ])->assertConflict()
            ->assertJsonPath('code', 'report_exists');

        $this->assertSame(1, Dispute::query()->count());
    }

    public function test_returns_422_when_the_category_is_inactive(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $category = $this->category();
        $category->forceFill(['is_active' => false])->save();
        $publicId = $this->accepted($customerToken, $cookToken, $kitchen, $dish);

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'report_category_unavailable');
    }

    public function test_admin_resolves_a_report_without_changing_the_wallet(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $adminToken = $this->adminToken();
        $category = $this->category();
        $publicId = $this->accepted($customerToken, $cookToken, $kitchen, $dish);
        $reportId = $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
        ])->assertCreated()->json('public_id');

        $this->withToken($adminToken)->patchJson('/api/v1/admin/reports/'.$reportId, [
            'status' => 'investigating',
        ])->assertOk()
            ->assertJsonPath('status', 'investigating');

        $this->withToken($adminToken)->patchJson('/api/v1/admin/reports/'.$reportId, [
            'status' => 'resolved',
            'resolution' => 'تم التواصل مع المطبخ',
            'refund_amount' => 1500,
        ])->assertOk()
            ->assertJsonPath('status', 'resolved')
            ->assertJsonPath('resolution', 'تم التواصل مع المطبخ')
            ->assertJsonPath('refund_amount', '1500.00');

        $this->assertSame('10000.00', KitchenWallet::query()->findOrFail($kitchen->id)->balance);
        $this->assertNotNull(Dispute::query()->firstOrFail()->resolved_at);

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
            'description' => 'ما زال مفتوحاً من جهة الزبون',
        ])->assertCreated();
    }

    public function test_returns_409_when_updating_a_closed_report(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $adminToken = $this->adminToken();
        $category = $this->category();
        $publicId = $this->accepted($customerToken, $cookToken, $kitchen, $dish);
        $reportId = $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
        ])->assertCreated()->json('public_id');

        $this->withToken($adminToken)->patchJson('/api/v1/admin/reports/'.$reportId, [
            'status' => 'rejected',
            'resolution' => 'لا يوجد خطأ',
        ])->assertOk();

        $this->withToken($adminToken)->patchJson('/api/v1/admin/reports/'.$reportId, [
            'status' => 'resolved',
        ])->assertConflict()
            ->assertJsonPath('code', 'report_closed');
    }

    public function test_renaming_a_category_does_not_rewrite_an_old_report(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $adminToken = $this->adminToken();
        $category = $this->category();
        $publicId = $this->accepted($customerToken, $cookToken, $kitchen, $dish);
        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/reports', [
            'category_id' => $category->public_id,
        ])->assertCreated();

        $this->withToken($adminToken)->patchJson('/api/v1/admin/report-categories/'.$category->public_id, [
            'name_ar' => 'تأخر التوصيل',
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('is_active', false);

        $this->assertSame('الطلب لم يصل', Dispute::query()->firstOrFail()->category);
        $this->withToken($customerToken)->getJson('/api/v1/report-categories')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    /**
     * @return array{0: string, 1: string, 2: Kitchen, 3: Dish}
     */
    private function counter(): array
    {
        $customerToken = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $cookToken = $this->tokenFor('+963944000020');
        $cook = User::query()->where('phone', '+963944000020')->firstOrFail();
        UserRole::query()->create(['user_id' => $cook->id, 'role' => AppRole::Cook]);
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $kitchen = Kitchen::query()->create([
            'owner_id' => $cook->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Approved,
            'is_open_now' => true,
        ]);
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

    private function accepted(string $customerToken, string $cookToken, Kitchen $kitchen, Dish $dish): string
    {
        $publicId = $this->place($customerToken, $kitchen, $dish);
        WalletTransaction::query()->create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::SignupBonus,
            'direction' => WalletTxDirection::Credit,
            'amount' => '10000',
        ]);
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')->assertOk();

        return $publicId;
    }

    private function category(): ReportCategory
    {
        return ReportCategory::query()->create([
            'name_ar' => 'الطلب لم يصل',
            'sort_order' => 1,
        ]);
    }

    private function adminToken(): string
    {
        $token = $this->tokenFor('+963944000030');
        $this->adminUser();

        return $token;
    }

    private function adminUser(): User
    {
        if (! User::query()->where('phone', '+963944000030')->exists()) {
            $this->tokenFor('+963944000030');
        }

        $admin = User::query()->where('phone', '+963944000030')->firstOrFail();

        if (! UserRole::query()->where('user_id', $admin->id)->where('role', AppRole::Admin)->exists()) {
            UserRole::query()->create(['user_id' => $admin->id, 'role' => AppRole::Admin]);
        }

        return $admin;
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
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
}
