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
use App\Models\Kitchen;
use App\Models\Notification;
use App\Models\Review;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_listing_reviews_without_a_token(): void
    {
        $this->getJson('/api/v1/kitchens/'.Str::uuid().'/reviews')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_401_when_rating_an_order_without_a_token(): void
    {
        $this->postJson('/api/v1/me/orders/'.Str::uuid().'/review', ['rating' => 5])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_customer_rates_a_delivered_order_and_the_kitchen_page_updates(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->delivered($customerToken, $cookToken, $kitchen, $dish);
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        $customer->forceFill(['name' => 'محمد'])->save();

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/review', [
            'rating' => 5,
            'comment' => 'الأكل كان ممتاز',
        ])->assertCreated()
            ->assertJsonPath('customer_name', 'محمد')
            ->assertJsonPath('rating', 5)
            ->assertJsonPath('comment', 'الأكل كان ممتاز');

        $this->assertSame(1, Review::query()->count());
        $this->assertSame('5.00', $kitchen->fresh()->rating_avg);
        $this->assertSame(1, $kitchen->fresh()->rating_count);

        $this->withToken($customerToken)->getJson('/api/v1/me/orders/'.$publicId)
            ->assertOk()
            ->assertJsonPath('review.rating', 5)
            ->assertJsonPath('review.comment', 'الأكل كان ممتاز');

        $this->withToken($customerToken)->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/reviews')
            ->assertOk()
            ->assertJsonPath('rating_avg', '5.00')
            ->assertJsonPath('rating_count', 1)
            ->assertJsonPath('stars.5', 1)
            ->assertJsonPath('stars.4', 0)
            ->assertJsonPath('data.0.customer_name', 'محمد')
            ->assertJsonPath('data.0.rating', 5)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 1);

        $this->assertSame(1, Notification::query()
            ->where('user_id', $customer->id)
            ->where('type', NotificationType::ReviewRequested)
            ->count());
    }

    public function test_returns_409_when_the_order_is_not_delivered(): void
    {
        [$customerToken, , $kitchen, $dish] = $this->counter();
        $publicId = $this->place($customerToken, $kitchen, $dish);

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/review', [
            'rating' => 4,
        ])->assertConflict()
            ->assertJsonPath('code', 'order_not_delivered')
            ->assertJsonPath('message', 'يمكن تقييم الطلب بعد التوصيل.');

        $this->assertSame(0, Review::query()->count());
    }

    public function test_returns_404_when_rating_another_customers_order(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->delivered($customerToken, $cookToken, $kitchen, $dish);
        $otherToken = $this->tokenFor('+963944000099');

        $this->withToken($otherToken)->postJson('/api/v1/me/orders/'.$publicId.'/review', [
            'rating' => 3,
        ])->assertNotFound()
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_returns_409_when_the_order_was_already_rated(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->delivered($customerToken, $cookToken, $kitchen, $dish);

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/review', [
            'rating' => 5,
        ])->assertCreated();

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/review', [
            'rating' => 1,
            'comment' => 'changed',
        ])->assertConflict()
            ->assertJsonPath('code', 'review_exists')
            ->assertJsonPath('message', 'تم تقييم هذا الطلب مسبقاً.');

        $this->assertSame(5, Review::query()->firstOrFail()->rating);
        $this->assertSame('5.00', $kitchen->fresh()->rating_avg);
    }

    public function test_returns_422_when_the_rating_is_outside_one_to_five(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->delivered($customerToken, $cookToken, $kitchen, $dish);

        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/review', [
            'rating' => 6,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['rating']);
    }

    public function test_filters_reviews_by_stars_and_keeps_the_full_histogram(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $first = $this->delivered($customerToken, $cookToken, $kitchen, $dish);
        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$first.'/review', [
            'rating' => 5,
        ])->assertCreated();

        $secondCustomer = $this->tokenFor('+963944000002');
        $second = User::query()->where('phone', '+963944000002')->firstOrFail();
        Address::query()->create([
            'user_id' => $second->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);
        $secondOrder = $this->delivered($secondCustomer, $cookToken, $kitchen, $dish);
        $this->withToken($secondCustomer)->postJson('/api/v1/me/orders/'.$secondOrder.'/review', [
            'rating' => 3,
            'comment' => 'عادي',
        ])->assertCreated();

        $this->assertSame('4.00', $kitchen->fresh()->rating_avg);
        $this->assertSame(2, $kitchen->fresh()->rating_count);

        $this->withToken($customerToken)->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/reviews?stars=5')
            ->assertOk()
            ->assertJsonPath('rating_avg', '4.00')
            ->assertJsonPath('rating_count', 2)
            ->assertJsonPath('stars.5', 1)
            ->assertJsonPath('stars.3', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.rating', 5)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_hides_an_invisible_review_from_the_list_and_the_average(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $publicId = $this->delivered($customerToken, $cookToken, $kitchen, $dish);
        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$publicId.'/review', [
            'rating' => 2,
        ])->assertCreated();

        Review::query()->firstOrFail()->forceFill(['is_visible' => false])->save();

        $this->withToken($customerToken)->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/reviews')
            ->assertOk()
            ->assertJsonPath('rating_avg', '0.00')
            ->assertJsonPath('rating_count', 0)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('stars.2', 0);
    }

    public function test_paginates_the_review_list(): void
    {
        [$customerToken, $cookToken, $kitchen, $dish] = $this->counter();
        $first = $this->delivered($customerToken, $cookToken, $kitchen, $dish);
        $this->withToken($customerToken)->postJson('/api/v1/me/orders/'.$first.'/review', [
            'rating' => 5,
        ])->assertCreated();

        $secondCustomer = $this->tokenFor('+963944000002');
        $second = User::query()->where('phone', '+963944000002')->firstOrFail();
        Address::query()->create([
            'user_id' => $second->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);
        $secondOrder = $this->delivered($secondCustomer, $cookToken, $kitchen, $dish);
        $this->withToken($secondCustomer)->postJson('/api/v1/me/orders/'.$secondOrder.'/review', [
            'rating' => 4,
        ])->assertCreated();

        $this->withToken($customerToken)->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/reviews?per_page=1&page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.rating', 4)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 2);

        $this->withToken($customerToken)->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/reviews?per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.rating', 5)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_returns_422_when_listing_reviews_without_an_address(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $kitchen = Kitchen::query()->create([
            'owner_id' => User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => KitchenStatus::Approved,
        ]);

        $this->withToken($token)->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/reviews')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'address_required');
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

    private function delivered(string $customerToken, string $cookToken, Kitchen $kitchen, Dish $dish): string
    {
        $publicId = $this->place($customerToken, $kitchen, $dish);
        WalletTransaction::query()->create([
            'kitchen_id' => $kitchen->id,
            'kind' => WalletTxKind::SignupBonus,
            'direction' => WalletTxDirection::Credit,
            'amount' => '10000',
        ]);
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/accept')->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'preparing',
        ])->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'ready_for_pickup',
        ])->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'picked_up',
        ])->assertOk();
        $this->withToken($cookToken)->postJson('/api/v1/me/kitchen/orders/'.$publicId.'/status', [
            'status' => 'delivered',
        ])->assertOk();

        return $publicId;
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
