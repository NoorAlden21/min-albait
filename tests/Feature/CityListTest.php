<?php

namespace Tests\Feature;

use App\Models\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CityListTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_active_cities(): void
    {
        $aleppo = $this->city('حلب', true);
        $damascus = $this->city('دمشق', true);
        $this->city('حمص', false);

        $this->getJson('/api/v1/cities')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'public_id' => $aleppo->public_id,
                'name_ar' => 'حلب',
            ])
            ->assertJsonFragment([
                'public_id' => $damascus->public_id,
                'name_ar' => 'دمشق',
            ])
            ->assertJsonMissing(['name_ar' => 'حمص']);
    }

    public function test_returns_an_empty_list_when_no_city_is_active(): void
    {
        $this->getJson('/api/v1/cities')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    private function city(string $name, bool $active): City
    {
        return City::query()->create([
            'name_ar' => $name,
            'is_active' => $active,
        ]);
    }
}
