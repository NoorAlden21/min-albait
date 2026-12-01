<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Models\City;
use App\Models\City;
use App\Models\Kitchen;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class KitchenApplicationTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_submitting_without_a_token(): void
    {
        $this->postJson('/api/v1/kitchens', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->getJson('/api/v1/me/kitchen')->assertUnauthorized();
        $this->patchJson('/api/v1/me/kitchen', [])->assertUnauthorized();
    }

    public function test_customer_submits_one_pending_kitchen_without_becoming_a_cook(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city();

        $this->withToken($token)->postJson('/api/v1/kitchens', $this->payload($city))
            ->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('name_ar', 'مطبخ نور')
            ->assertJsonPath('bio_ar', null)
            ->assertJsonPath('review', null)
            ->assertJsonPath('city.public_id', $city->public_id)
            ->assertJsonPath('city.name_ar', 'دمشق')
            ->assertJsonMissingPath('owner');

        $user = User::query()->where('phone', '+963944000001')->firstOrFail();
        $kitchen = $user->kitchen;

        $this->assertInstanceOf(Kitchen::class, $kitchen);
        $this->assertSame(KitchenStatus::Pending, $kitchen->status);
        $this->assertFalse($user->hasRole(AppRole::Cook));
        $this->assertSame('0.00', $kitchen->wallet->balance);
        $this->assertSame(0, WalletTransaction::query()->where('kitchen_id', $kitchen->id)->count());

        $this->withToken($token)->getJson('/api/v1/me/kitchen')
            ->assertOk()
            ->assertJsonPath('public_id', $kitchen->public_id);

        $this->withToken($token)->postJson('/api/v1/kitchens', $this->payload($city))
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_exists')
            ->assertJsonPath('message', 'لديك مطبخ بالفعل.');
    }

    public function test_returns_422_when_the_application_is_empty(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/kitchens', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name_ar', 'city_id', 'latitude', 'longitude']);
    }

    public function test_returns_422_city_unavailable_for_an_inactive_city(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city(false);

        $this->withToken($token)->postJson('/api/v1/kitchens', $this->payload($city))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'city_unavailable')
            ->assertJsonPath('message', 'المدينة غير متاحة.');
    }

    public function test_returns_404_when_the_customer_has_no_kitchen(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->getJson('/api/v1/me/kitchen')
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');
    }

    public function test_editing_a_rejected_kitchen_returns_it_to_pending(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city();
        $created = $this->withToken($token)->postJson('/api/v1/kitchens', $this->payload($city))->assertCreated();
        $kitchen = Kitchen::query()->where('public_id', $created->json('public_id'))->firstOrFail();
        $kitchen->status = KitchenStatus::Rejected;
        $kitchen->save();

        $this->withToken($token)->patchJson('/api/v1/me/kitchen', [
            'name_ar' => 'مطبخ البيت',
            'bio_ar' => 'أكل بيتي',
            'city_id' => $city->public_id,
            'latitude' => 33.52,
            'longitude' => 36.28,
        ])->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('name_ar', 'مطبخ البيت')
            ->assertJsonPath('bio_ar', 'أكل بيتي');

        $this->assertSame(KitchenStatus::Pending, $kitchen->fresh()->status);
    }

    public function test_returns_409_when_an_approved_kitchen_is_edited(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city();
        $created = $this->withToken($token)->postJson('/api/v1/kitchens', $this->payload($city))->assertCreated();
        $kitchen = Kitchen::query()->where('public_id', $created->json('public_id'))->firstOrFail();
        $kitchen->status = KitchenStatus::Approved;
        $kitchen->save();

        $this->withToken($token)->patchJson('/api/v1/me/kitchen', $this->payload($city, 'اسم جديد'))
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_locked')
            ->assertJsonPath('message', 'لا يمكن تعديل المطبخ في هذه الحالة.');

        $this->assertSame('مطبخ نور', $kitchen->fresh()->name_ar);
    }

    public function test_returns_409_when_a_closed_kitchen_still_occupies_the_owner(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city();
        $created = $this->withToken($token)->postJson('/api/v1/kitchens', $this->payload($city))->assertCreated();
        Kitchen::query()->where('public_id', $created->json('public_id'))->firstOrFail()->delete();

        $this->withToken($token)->postJson('/api/v1/kitchens', $this->payload($city))
            ->assertConflict()
            ->assertJsonPath('code', 'kitchen_exists');
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function city(bool $active = true): City
    {
        return City::query()->create([
            'name_ar' => 'دمشق',
            'is_active' => $active,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(City $city, string $name = 'مطبخ نور'): array
    {
        return [
            'name_ar' => $name,
            'city_id' => $city->public_id,
            'latitude' => 33.5138,
            'longitude' => 36.2765,
        ];
    }
}
