<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\DeliveryStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PromoFunder;
use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use App\Models\Address;
use App\Models\City;
use App\Models\Delivery;
use App\Models\DeliveryFeeTier;
use App\Models\Dish;
use App\Models\District;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaInvariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_grants_customer_and_kitchen_creation_opens_a_zero_wallet(): void
    {
        $owner = User::factory()->create();
        $district = $this->district();

        $this->assertTrue($owner->hasRole(AppRole::Customer));
        $this->assertSame('1800', DB::table('app_settings')->where('key', 'default_commission_bps')->value('value'));

        $kitchen = $this->kitchen($owner, $district);
        $kitchen->load('wallet');

        $this->assertNotNull($kitchen->public_id);
        $this->assertNotNull($kitchen->wallet);
        $this->assertSame('0.00', $kitchen->wallet->balance);
        $this->assertSame('SYP', $kitchen->wallet->currency);

        $point = DB::selectOne(
            'select ST_Y(location::geometry) as lat, ST_X(location::geometry) as lng from kitchens where id = ?',
            [$kitchen->id],
        );

        $this->assertEqualsWithDelta(33.5138, (float) $point->lat, 0.00001);
        $this->assertEqualsWithDelta(36.2765, (float) $point->lng, 0.00001);
    }

    public function test_wallet_trigger_updates_balance_and_allows_it_to_go_negative(): void
    {
        [$customer, $kitchen] = $this->customerAndKitchen();

        $credit = WalletTransaction::create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::Topup,
            'direction' => WalletTxDirection::Credit,
            'amount' => 5000,
        ]);

        $kitchen->wallet->refresh();
        $credit->refresh();

        $this->assertSame('5000.00', $credit->balance_after);
        $this->assertSame('5000.00', $kitchen->wallet->balance);

        WalletTransaction::create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::Adjustment,
            'direction' => WalletTxDirection::Debit,
            'amount' => 8000,
        ]);

        $kitchen->wallet->refresh();
        $this->assertSame('-3000.00', $kitchen->wallet->balance);

        $order = $this->order($customer, $kitchen);

        WalletTransaction::create([
            'kitchen_id' => $kitchen->id,
            'order_id' => $order->id,
            'kind' => WalletTxKind::Commission,
            'direction' => WalletTxDirection::Debit,
            'amount' => 1800,
        ]);

        WalletTransaction::create([
            'kitchen_id' => $kitchen->id,
            'order_id' => $order->id,
            'kind' => WalletTxKind::Adjustment,
            'direction' => WalletTxDirection::Credit,
            'amount' => 100,
        ]);

        $this->assertDatabaseRejects(fn () => WalletTransaction::create([
            'kitchen_id' => $kitchen->id,
            'order_id' => $order->id,
            'kind' => WalletTxKind::Commission,
            'direction' => WalletTxDirection::Debit,
            'amount' => 1800,
        ]), '23505');
    }

    public function test_orders_keep_money_identity_and_reject_self_ordering(): void
    {
        [$customer, $kitchen, $owner] = $this->customerAndKitchen();

        $order = $this->order($customer, $kitchen, [
            'discount' => 2000,
            'discount_funded_by' => PromoFunder::Platform,
            'kitchen_payable' => 8000,
            'total' => 9500,
            'commission_base' => 10000,
            'commission_amount' => 1800,
        ]);

        $this->assertMatchesRegularExpression('/^MB-\d+$/', $order->order_number);
        $this->assertNotNull($order->public_id);

        $this->assertDatabaseRejects(fn () => $this->order($owner, $kitchen), 'P0001');

        $this->assertDatabaseRejects(fn () => $this->order($customer, $kitchen, [
            'commission_amount' => 1801,
        ]), '23514');

        $this->assertDatabaseRejects(fn () => $this->order($customer, $kitchen, [
            'discount' => 2000,
            'discount_funded_by' => PromoFunder::Platform,
            'kitchen_payable' => 8000,
            'total' => 9500,
            'commission_base' => 8000,
            'commission_amount' => 1440,
        ]), '23514');

        $this->assertDatabaseRejects(fn () => $this->order($customer, $kitchen, [
            'order_type' => OrderType::Scheduled,
        ]), '23514');

        $this->assertDatabaseRejects(fn () => $this->order($customer, $kitchen, [
            'scheduled_for' => now()->addDay(),
        ]), '23514');
    }

    public function test_order_items_delivery_guards_and_phone_reuse(): void
    {
        [$customer, $kitchen] = $this->customerAndKitchen();
        $order = $this->order($customer, $kitchen);
        $dish = Dish::create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'كبة',
            'price' => 4000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'dish_id' => $dish->id,
            'dish_name_snapshot' => 'كبة',
            'unit_price' => 4000,
            'quantity' => 2,
            'line_total' => 8000,
        ]);

        $this->assertDatabaseRejects(fn () => Dish::create([
            'kitchen_id' => $kitchen->id,
            'name_ar' => 'سعر مكسور',
            'price' => 1500.5,
        ]), '23514');

        $this->assertDatabaseRejects(fn () => OrderItem::create([
            'order_id' => $order->id,
            'dish_id' => $dish->id,
            'dish_name_snapshot' => 'كبة',
            'unit_price' => 4000,
            'quantity' => 2,
            'line_total' => 7000,
        ]), '23514');

        $courier = User::factory()->create();
        Driver::create([
            'user_id' => $courier->id,
            'city_id' => $kitchen->district->city_id,
            'max_order_cash' => 20000,
        ]);
        Driver::create([
            'user_id' => $kitchen->owner_id,
            'city_id' => $kitchen->district->city_id,
        ]);

        Delivery::create([
            'order_id' => $order->id,
            'driver_id' => $courier->id,
            'status' => DeliveryStatus::Unassigned,
            'driver_earning' => 1500,
        ]);

        $this->assertDatabaseRejects(fn () => Delivery::query()->whereKey(
            Delivery::query()->where('order_id', $order->id)->value('id')
        )->update(['driver_id' => $kitchen->owner_id]), 'P0001');

        $phone = '+963944000001';
        $closed = User::factory()->create(['phone' => $phone]);
        $closed->delete();

        $rejoined = User::factory()->create(['phone' => $phone]);
        $this->assertNotSame($closed->id, $rejoined->id);

        $this->assertDatabaseRejects(
            fn () => User::factory()->create(['phone' => $phone]),
            '23505',
        );
    }

    public function test_one_default_address_and_active_fee_tiers_cannot_overlap(): void
    {
        $user = User::factory()->create();
        $district = $this->district();

        Address::create([
            'user_id' => $user->id,
            'district_id' => $district->id,
            'street_text' => 'شارع بغداد',
            'is_default' => true,
        ]);

        $this->assertDatabaseRejects(fn () => Address::create([
            'user_id' => $user->id,
            'district_id' => $district->id,
            'street_text' => 'المزة',
            'is_default' => true,
        ]), '23505');

        DeliveryFeeTier::create([
            'city_id' => $district->city_id,
            'min_km' => 0,
            'max_km' => 2.5,
            'fee' => 1000,
        ]);

        DeliveryFeeTier::create([
            'city_id' => $district->city_id,
            'min_km' => 2,
            'max_km' => 4,
            'fee' => 2000,
            'is_active' => false,
        ]);

        $this->assertDatabaseRejects(fn () => DeliveryFeeTier::create([
            'city_id' => $district->city_id,
            'min_km' => 2,
            'max_km' => 5,
            'fee' => 2500,
        ]), '23P01');
    }

    private function assertDatabaseRejects(callable $action, string $sqlState): void
    {
        DB::beginTransaction();

        try {
            $action();
            DB::rollBack();
            $this->fail('Expected the database to reject this write.');
        } catch (QueryException $exception) {
            DB::rollBack();
            $this->assertSame($sqlState, $exception->errorInfo[0] ?? null);
        }
    }

    private function district(): District
    {
        $city = City::create([
            'name_ar' => 'دمشق',
            'name_en' => 'Damascus',
            'is_active' => true,
        ]);

        return District::create([
            'city_id' => $city->id,
            'name_ar' => 'المزة',
            'center_latitude' => 33.5138000,
            'center_longitude' => 36.2765000,
        ]);
    }

    private function kitchen(User $owner, District $district): Kitchen
    {
        return Kitchen::create([
            'owner_id' => $owner->id,
            'district_id' => $district->id,
            'name_ar' => 'مطبخ الاختبار',
            'latitude' => 33.5138000,
            'longitude' => 36.2765000,
        ]);
    }

    /**
     * @return array{0: User, 1: Kitchen, 2: User}
     */
    private function customerAndKitchen(): array
    {
        $owner = User::factory()->create();
        $customer = User::factory()->create();
        $kitchen = $this->kitchen($owner, $this->district());

        return [$customer, $kitchen, $owner];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function order(User $customer, Kitchen $kitchen, array $overrides = []): Order
    {
        return Order::create(array_merge([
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
        ], $overrides));
    }
}
