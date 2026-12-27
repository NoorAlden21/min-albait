<?php

namespace Tests\Feature;

use App\Enums\KitchenStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use App\Models\Kitchen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class NearbyKitchenCatalogTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_hides_a_kitchen_beyond_eight_kilometers(): void
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $token = $this->customerToken($city);
        $near = $this->kitchen($city, 'مطبخ قريب', 33.5138, 36.2765);
        $far = $this->kitchen($city, 'مطبخ بعيد', 33.6000, 36.4000);
        $this->feeTier($city);

        $this->withToken($token)->getJson('/api/v1/kitchens')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $near->public_id)
            ->assertJsonMissing(['public_id' => $far->public_id]);

        $this->withToken($token)->getJson('/api/v1/kitchens/'.$far->public_id)
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');
    }

    public function test_returns_422_when_the_customer_has_no_address(): void
    {
        $token = $this->verifyCode('+963944000001', $this->sendCode('+963944000001'))->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/kitchens')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'address_required')
            ->assertJsonPath('message', 'أضف عنوان توصيل أولاً.');
    }

    private function customerToken(City $city): string
    {
        $token = $this->verifyCode('+963944000001', $this->sendCode('+963944000001'))->assertOk()->json('token');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        Address::query()->create([
            'user_id' => $customer->id,
            'city_id' => $city->id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);

        return $token;
    }

    private function kitchen(City $city, string $name, float $latitude, float $longitude): Kitchen
    {
        return Kitchen::query()->create([
            'owner_id' => User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => $name,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'status' => KitchenStatus::Approved,
            'is_open_now' => true,
        ]);
    }

    private function feeTier(City $city): void
    {
        DeliveryFeeTier::query()->create([
            'city_id' => $city->id,
            'min_km' => 0,
            'max_km' => 8,
            'fee' => 1500,
        ]);
    }
}
