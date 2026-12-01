<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\City;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class AddressTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_saving_an_address_without_a_token(): void
    {
        $this->postJson('/api/v1/me/addresses', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_the_first_address_becomes_the_default_and_a_later_default_replaces_it(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city();

        $first = $this->withToken($token)->postJson('/api/v1/me/addresses', $this->payload($city))
            ->assertCreated()
            ->assertJsonPath('street_text', 'حي البرامكة')
            ->assertJsonPath('building_notes', null)
            ->assertJsonPath('is_default', true)
            ->assertJsonPath('city.public_id', $city->public_id)
            ->assertJsonPath('latitude', '33.5138000');

        $second = $this->withToken($token)->postJson('/api/v1/me/addresses', $this->payload($city, [
            'street_text' => 'شارع بغداد',
            'label' => 'العمل',
            'is_default' => false,
        ]))->assertCreated()
            ->assertJsonPath('is_default', false)
            ->assertJsonPath('label', 'العمل');

        $this->withToken($token)->getJson('/api/v1/me/addresses')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.public_id', $first->json('public_id'));

        $this->withToken($token)->patchJson('/api/v1/me/addresses/'.$second->json('public_id'), [
            'is_default' => true,
            'building_notes' => 'البناء الأخضر، الطابق الثاني',
        ])->assertOk()
            ->assertJsonPath('is_default', true)
            ->assertJsonPath('building_notes', 'البناء الأخضر، الطابق الثاني');

        $this->assertFalse(Address::query()->where('public_id', $first->json('public_id'))->firstOrFail()->is_default);
        $this->assertTrue(Address::query()->where('public_id', $second->json('public_id'))->firstOrFail()->is_default);
    }

    public function test_returns_422_when_the_pin_or_street_is_missing(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/me/addresses', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_id', 'street_text', 'latitude', 'longitude']);
    }

    public function test_returns_422_city_unavailable_for_an_inactive_city(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city(false);

        $this->withToken($token)->postJson('/api/v1/me/addresses', $this->payload($city))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'city_unavailable')
            ->assertJsonPath('message', 'المدينة غير متاحة.');
    }

    public function test_returns_404_when_the_address_belongs_to_someone_else(): void
    {
        $token = $this->tokenFor('+963944000001');
        $city = $this->city();
        $other = Address::query()->create([
            'user_id' => User::factory()->create()->id,
            'city_id' => $city->id,
            'street_text' => 'شارع بغداد',
            'latitude' => 33.52,
            'longitude' => 36.28,
        ]);

        $this->withToken($token)->patchJson('/api/v1/me/addresses/'.$other->public_id, [
            'street_text' => 'مسروق',
        ])->assertNotFound()
            ->assertJsonPath('code', 'address_not_found')
            ->assertJsonPath('message', 'العنوان غير موجود.');

        $this->assertSame('شارع بغداد', $other->fresh()->street_text);
    }

    public function test_deletes_an_address(): void
    {
        $token = $this->tokenFor('+963944000001');
        $created = $this->withToken($token)->postJson('/api/v1/me/addresses', $this->payload($this->city()))
            ->assertCreated();

        $this->withToken($token)->deleteJson('/api/v1/me/addresses/'.$created->json('public_id'))
            ->assertNoContent();

        $this->assertNull(Address::query()->where('public_id', $created->json('public_id'))->first());
        $this->withToken($token)->getJson('/api/v1/me/addresses')->assertJsonCount(0, 'data');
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(City $city, array $overrides = []): array
    {
        return array_merge([
            'city_id' => $city->public_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
        ], $overrides);
    }
}
