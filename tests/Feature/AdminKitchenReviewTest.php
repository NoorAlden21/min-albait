<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Kitchen;
use App\Models\KitchenVerification;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class AdminKitchenReviewTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_403_when_a_customer_reviews_kitchens(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->getJson('/api/v1/admin/kitchens')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_returns_401_when_reviewing_without_a_token(): void
    {
        $this->getJson('/api/v1/admin/kitchens')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_422_when_the_status_filter_is_unknown(): void
    {
        [$token] = $this->admin('+963944000010');

        $this->withToken($token)->getJson('/api/v1/admin/kitchens?status=open')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_approval_grants_cook_once_and_a_second_approval_changes_nothing(): void
    {
        [$token, $admin] = $this->admin('+963944000010');
        $kitchen = $this->pendingKitchen();

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'approve'))
            ->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('review.result', 'passed')
            ->assertJsonPath('owner.public_id', $kitchen->owner->public_id);

        $this->assertTrue($kitchen->owner->fresh()->hasRole(AppRole::Cook));
        $this->assertSame('0.00', $kitchen->wallet->fresh()->balance);
        $this->assertSame(1, AuditLog::query()->where('action', 'kitchen.approved')->where('actor_id', $admin->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'role.granted')->count());
        $this->assertSame(0, WalletTransaction::query()->where('kind', 'signup_bonus')->count());

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'approve'))->assertOk();

        $this->assertSame(1, AuditLog::query()->where('action', 'kitchen.approved')->count());
        $this->assertSame(1, KitchenVerification::query()->where('kitchen_id', $kitchen->id)->count());
    }

    public function test_approval_credits_the_signup_bonus_when_one_is_configured(): void
    {
        [$token] = $this->admin('+963944000010');
        $kitchen = $this->pendingKitchen();
        DB::table('app_settings')->where('key', 'default_signup_bonus')->update(['value' => '5000']);

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'approve'))->assertOk();

        $this->assertSame('5000.00', $kitchen->wallet->fresh()->balance);
        $this->assertSame(1, WalletTransaction::query()->where('kitchen_id', $kitchen->id)->where('kind', 'signup_bonus')->count());

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'approve'))->assertOk();

        $this->assertSame(1, WalletTransaction::query()->where('kind', 'signup_bonus')->count());
    }

    public function test_rejection_leaves_the_cook_role_off_and_a_second_rejection_is_unchanged(): void
    {
        [$token, $admin] = $this->admin('+963944000010');
        $kitchen = $this->pendingKitchen();

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'reject'), [
            'notes' => 'صورة المطبخ غير واضحة.',
        ])->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('review.result', 'failed')
            ->assertJsonPath('review.notes', 'صورة المطبخ غير واضحة.');

        $this->assertFalse($kitchen->owner->fresh()->hasRole(AppRole::Cook));
        $this->assertSame(1, AuditLog::query()->where('action', 'kitchen.rejected')->where('actor_id', $admin->id)->count());

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'reject'), [
            'notes' => 'ملاحظة أخرى',
        ])->assertOk()
            ->assertJsonPath('review.notes', 'صورة المطبخ غير واضحة.');

        $this->assertSame(1, KitchenVerification::query()->where('kitchen_id', $kitchen->id)->count());
    }

    public function test_returns_409_when_a_rejected_kitchen_is_approved(): void
    {
        [$token] = $this->admin('+963944000010');
        $kitchen = $this->pendingKitchen();
        $kitchen->status = KitchenStatus::Rejected;
        $kitchen->save();

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'approve'))
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_pending')
            ->assertJsonPath('message', 'لا يمكن مراجعة المطبخ في هذه الحالة.');
    }

    public function test_lists_pending_kitchens_and_can_filter_by_status(): void
    {
        [$token] = $this->admin('+963944000010');
        $pending = $this->pendingKitchen('مطبخ الانتظار');
        $approved = $this->pendingKitchen('مطبخ المعتمد');
        $approved->status = KitchenStatus::Approved;
        $approved->save();

        $this->withToken($token)->getJson('/api/v1/admin/kitchens?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $pending->public_id);

        $this->withToken($token)->getJson('/api/v1/admin/kitchens?status=approved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $approved->public_id);
    }

    public function test_returns_404_for_an_unknown_kitchen(): void
    {
        [$token] = $this->admin('+963944000010');

        $this->withToken($token)->postJson('/api/v1/admin/kitchens/6f1c0e3a-1b2c-4d5e-8f90-a1b2c3d4e5f6/approve')
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');
    }

    public function test_returns_403_when_approving_a_banned_owners_kitchen(): void
    {
        [$token] = $this->admin('+963944000010');
        $kitchen = $this->pendingKitchen();
        $kitchen->owner->forceFill(['is_active' => false])->save();

        $this->withToken($token)->postJson($this->reviewUrl($kitchen, 'approve'))
            ->assertForbidden()
            ->assertJsonPath('code', 'account_disabled');

        $this->assertSame(KitchenStatus::Pending, $kitchen->fresh()->status);
        $this->assertFalse($kitchen->owner->fresh()->hasRole(AppRole::Cook));
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    /**
     * @return array{0: string, 1: User}
     */
    private function admin(string $phone): array
    {
        $token = $this->tokenFor($phone);
        $admin = User::query()->where('phone', $phone)->firstOrFail();
        UserRole::query()->create([
            'user_id' => $admin->id,
            'role' => AppRole::Admin,
        ]);

        return [$token, $admin];
    }

    private function pendingKitchen(string $name = 'مطبخ نور'): Kitchen
    {
        $city = City::query()->create([
            'name_ar' => 'دمشق',
            'is_active' => true,
        ]);

        return Kitchen::query()->create([
            'owner_id' => User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => $name,
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Pending,
        ]);
    }

    private function reviewUrl(Kitchen $kitchen, string $action): string
    {
        return '/api/v1/admin/kitchens/'.$kitchen->public_id.'/'.$action;
    }
}
