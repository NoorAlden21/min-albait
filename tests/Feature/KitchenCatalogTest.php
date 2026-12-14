<?php

namespace Tests\Feature;

use App\Enums\KitchenStatus;
use App\Models\City;
use App\Models\Cuisine;
use App\Models\Kitchen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class KitchenCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_approved_kitchens_without_a_token(): void
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $open = $this->kitchen($city, 'مطبخ نور', KitchenStatus::Approved, true);
        $open->owner->forceFill(['name' => 'نور'])->save();
        $open->forceFill(['rating_avg' => '4.50', 'rating_count' => 3])->save();
        $closed = $this->kitchen($city, 'مطبخ البيت', KitchenStatus::Approved, false);
        $this->kitchen($city, 'مطبخ معلق', KitchenStatus::Pending, false);
        $this->kitchen($city, 'مطبخ موقوف', KitchenStatus::Suspended, true);
        $hidden = $this->kitchen($city, 'مطبخ محذوف', KitchenStatus::Approved, true);
        $hidden->delete();
        $cuisine = Cuisine::query()->create(['name_ar' => 'بيتي']);
        $open->cuisines()->attach($cuisine->id);

        $this->getJson('/api/v1/kitchens')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'public_id' => $open->public_id,
                'name_ar' => 'مطبخ نور',
                'is_open_now' => true,
                'rating_avg' => '4.50',
                'rating_count' => 3,
                'cook' => ['name' => 'نور'],
            ])
            ->assertJsonFragment([
                'public_id' => $closed->public_id,
                'is_open_now' => false,
            ])
            ->assertJsonFragment(['name_ar' => 'بيتي'])
            ->assertJsonMissing(['name_ar' => 'مطبخ معلق'])
            ->assertJsonMissing(['name_ar' => 'مطبخ موقوف'])
            ->assertJsonMissing(['name_ar' => 'مطبخ محذوف'])
            ->assertJsonMissingPath('data.0.owner')
            ->assertJsonMissingPath('data.0.review');
    }

    public function test_filters_by_an_active_city(): void
    {
        $damascus = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $aleppo = City::query()->create(['name_ar' => 'حلب', 'is_active' => true]);
        $inactive = City::query()->create(['name_ar' => 'حمص', 'is_active' => false]);
        $shown = $this->kitchen($damascus, 'مطبخ نور', KitchenStatus::Approved, true);
        $this->kitchen($aleppo, 'مطبخ حلب', KitchenStatus::Approved, true);

        $this->getJson('/api/v1/kitchens?city_id='.$damascus->public_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $shown->public_id);

        $this->getJson('/api/v1/kitchens?city_id='.$inactive->public_id)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'city_unavailable')
            ->assertJsonPath('message', 'المدينة غير متاحة.');

        $this->getJson('/api/v1/kitchens?city_id='.Str::uuid())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'city_unavailable');
    }

    public function test_shows_an_approved_kitchen_and_hides_one_that_is_not(): void
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $kitchen = $this->kitchen($city, 'مطبخ نور', KitchenStatus::Approved, true);
        $kitchen->owner->forceFill(['name' => 'نور'])->save();
        $kitchen->forceFill([
            'bio_ar' => 'طبخ بيتي',
            'rating_avg' => '4.50',
            'rating_count' => 2,
        ])->save();
        $pending = $this->kitchen($city, 'مطبخ معلق', KitchenStatus::Pending, false);

        $this->getJson('/api/v1/kitchens/'.$kitchen->public_id)
            ->assertOk()
            ->assertJsonPath('public_id', $kitchen->public_id)
            ->assertJsonPath('bio_ar', 'طبخ بيتي')
            ->assertJsonPath('is_open_now', true)
            ->assertJsonPath('rating_avg', '4.50')
            ->assertJsonPath('rating_count', 2)
            ->assertJsonPath('cook.name', 'نور')
            ->assertJsonPath('city.public_id', $city->public_id)
            ->assertJsonMissingPath('status')
            ->assertJsonMissingPath('cook.phone')
            ->assertJsonMissingPath('owner');

        $this->getJson('/api/v1/kitchens/'.$pending->public_id)
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found')
            ->assertJsonPath('message', 'المطبخ غير موجود.');

        $this->getJson('/api/v1/kitchens/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');

        $kitchen->delete();

        $this->getJson('/api/v1/kitchens/'.$kitchen->public_id)
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');
    }

    public function test_filters_by_cuisine_and_whether_the_kitchen_is_open(): void
    {
        $city = City::query()->create(['name_ar' => 'دمشق', 'is_active' => true]);
        $open = $this->kitchen($city, 'مطبخ نور', KitchenStatus::Approved, true);
        $closed = $this->kitchen($city, 'مطبخ البيت', KitchenStatus::Approved, false);
        $home = Cuisine::query()->create(['name_ar' => 'بيتي']);
        $grill = Cuisine::query()->create(['name_ar' => 'مشاوي']);
        $open->cuisines()->attach($home->id);
        $closed->cuisines()->attach($grill->id);

        $this->getJson('/api/v1/kitchens?cuisine_id='.$home->public_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $open->public_id);

        $this->getJson('/api/v1/kitchens?is_open_now=false')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $closed->public_id);

        $this->getJson('/api/v1/kitchens?is_open_now=true&cuisine_id='.$grill->public_id)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/kitchens?cuisine_id='.Str::uuid())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'cuisine_unavailable')
            ->assertJsonPath('message', 'نوع الطعام غير متاح.');

        $this->getJson('/api/v1/kitchens?is_open_now=maybe')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_open_now']);
    }

    private function kitchen(City $city, string $name, KitchenStatus $status, bool $open): Kitchen
    {
        return Kitchen::query()->create([
            'owner_id' => User::factory()->create()->id,
            'city_id' => $city->id,
            'name_ar' => $name,
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => $status,
            'is_open_now' => $open,
        ]);
    }
}
