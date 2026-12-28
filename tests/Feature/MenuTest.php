<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\Cuisine;
use App\Models\Dish;
use App\Models\DishCategory;
use App\Models\Kitchen;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    public function test_returns_401_when_adding_a_dish_without_a_token(): void
    {
        $this->postJson('/api/v1/me/dishes', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_adds_a_dish(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
        ])->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_returns_409_when_the_kitchen_is_not_approved(): void
    {
        [$token, , $kitchen] = $this->cook(KitchenStatus::Pending);

        $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
        ])->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_approved')
            ->assertJsonPath('message', 'لا يمكن تعديل قائمة الطعام قبل اعتماد المطبخ.');

        $this->withToken($this->customerToken($kitchen))->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/dishes')
            ->assertNotFound()
            ->assertJsonPath('code', 'kitchen_not_found');
    }

    public function test_cook_creates_a_dish_and_can_hide_it_from_the_public_menu(): void
    {
        [$token, , $kitchen] = $this->cook();
        $category = DishCategory::query()->create([
            'name_ar' => 'مشاوي',
            'sort_order' => 1,
        ]);

        $created = $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'description_ar' => 'كبة مقلية',
            'price' => 8000,
            'category_id' => $category->public_id,
        ])->assertCreated()
            ->assertJsonPath('name_ar', 'كبة')
            ->assertJsonPath('price', '8000.00')
            ->assertJsonPath('prep_minutes', null)
            ->assertJsonPath('availability', 'preorder')
            ->assertJsonPath('preorder_lead_hours', null)
            ->assertJsonPath('image_url', null)
            ->assertJsonPath('is_active', true)
            ->assertJsonPath('category.public_id', $category->public_id);

        $this->withToken($this->customerToken($kitchen))->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/dishes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $created->json('public_id'));

        $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('is_active', false);

        $this->withToken($this->customerToken($kitchen))->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/dishes')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($token)->getJson('/api/v1/me/dishes')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($token)->deleteJson('/api/v1/me/dishes/'.$created->json('public_id'))
            ->assertNoContent();

        $this->assertNotNull(Dish::withTrashed()->where('public_id', $created->json('public_id'))->first()?->deleted_at);
        $this->withToken($token)->getJson('/api/v1/me/dishes')->assertJsonCount(0, 'data');
    }

    public function test_saves_prep_minutes_and_ignores_an_image_url(): void
    {
        [$token, , $kitchen] = $this->cook();

        $created = $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
            'prep_minutes' => 25,
            'image_url' => 'https://example.test/dish.jpg',
        ])->assertCreated()
            ->assertJsonPath('prep_minutes', 25)
            ->assertJsonPath('image_url', null);

        $this->withToken($this->customerToken($kitchen))->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/dishes')
            ->assertOk()
            ->assertJsonPath('data.0.prep_minutes', 25)
            ->assertJsonPath('data.0.image_url', null);

        $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'prep_minutes' => null,
            'image_url' => 'https://example.test/other.jpg',
        ])->assertOk()
            ->assertJsonPath('prep_minutes', null)
            ->assertJsonPath('image_url', null);

        $this->assertNull(Dish::query()->where('public_id', $created->json('public_id'))->firstOrFail()->image_url);

        $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
            'prep_minutes' => 1441,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['prep_minutes']);
    }

    public function test_returns_422_when_the_price_is_not_a_whole_pound(): void
    {
        [$token] = $this->cook();

        $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000.5,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);
    }

    public function test_returns_422_category_unavailable_for_an_unknown_category(): void
    {
        [$token] = $this->cook();

        $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
            'category_id' => '6f1c0e3a-1b2c-4d5e-8f90-a1b2c3d4e5f6',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'category_unavailable')
            ->assertJsonPath('message', 'التصنيف غير متاح.');
    }

    public function test_returns_404_when_the_dish_belongs_to_another_kitchen(): void
    {
        [$token] = $this->cook();
        $other = $this->kitchenFor(User::factory()->create(), KitchenStatus::Approved);
        $dish = Dish::query()->create([
            'kitchen_id' => $other->id,
            'name_ar' => 'يبرق',
            'price' => 9000,
        ]);

        $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$dish->public_id, [
            'name_ar' => 'مسروق',
        ])->assertNotFound()
            ->assertJsonPath('code', 'dish_not_found');

        $this->assertSame('يبرق', $dish->fresh()->name_ar);
    }

    public function test_replacing_cuisines_keeps_only_the_latest_set(): void
    {
        [$token, , $kitchen] = $this->cook();
        $home = Cuisine::query()->create(['name_ar' => 'بيتي']);
        $grill = Cuisine::query()->create(['name_ar' => 'مشاوي']);

        $this->withToken($token)->putJson('/api/v1/me/kitchen/cuisines', [
            'cuisine_ids' => [$grill->public_id, $home->public_id],
        ])->assertOk()
            ->assertJsonCount(2, 'cuisines');

        $this->withToken($token)->putJson('/api/v1/me/kitchen/cuisines', [
            'cuisine_ids' => [$home->public_id],
        ])->assertOk()
            ->assertJsonPath('cuisines.0.public_id', $home->public_id);

        $this->assertSame([$home->id], $kitchen->cuisines()->pluck('cuisines.id')->all());

        $this->withToken($token)->putJson('/api/v1/me/kitchen/cuisines', [
            'cuisine_ids' => ['6f1c0e3a-1b2c-4d5e-8f90-a1b2c3d4e5f6'],
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'cuisine_unavailable');

        $this->assertSame([$home->id], $kitchen->cuisines()->pluck('cuisines.id')->all());
    }

    public function test_admin_creates_a_category_and_a_cuisine(): void
    {
        [$token] = $this->admin('+963944000010');

        $category = $this->withToken($token)->postJson('/api/v1/admin/dish-categories', [
            'name_ar' => 'مقبلات',
            'sort_order' => 2,
        ])->assertCreated()
            ->assertJsonPath('name_ar', 'مقبلات')
            ->assertJsonPath('sort_order', 2);

        $this->getJson('/api/v1/dish-categories')
            ->assertOk()
            ->assertJsonPath('data.0.public_id', $category->json('public_id'));

        $cuisine = $this->withToken($token)->postJson('/api/v1/admin/cuisines', [
            'name_ar' => 'شامي',
            'name_en' => 'Levantine',
        ])->assertCreated()
            ->assertJsonPath('name_en', 'Levantine');

        $this->getJson('/api/v1/cuisines')
            ->assertOk()
            ->assertJsonPath('data.0.public_id', $cuisine->json('public_id'));
    }

    private function tokenFor(string $phone): string
    {
        return $this->verifyCode($phone, $this->sendCode($phone))->assertOk()->json('token');
    }

    private function customerToken(Kitchen $kitchen): string
    {
        $token = $this->tokenFor('+963944000001');
        $customer = User::query()->where('phone', '+963944000001')->firstOrFail();
        Address::query()->firstOrCreate(
            ['user_id' => $customer->id, 'is_default' => true],
            [
                'city_id' => $kitchen->city_id,
                'street_text' => 'حي البرامكة',
                'latitude' => 33.5138,
                'longitude' => 36.2765,
            ],
        );

        return $token;
    }

    /**
     * @return array{0: string, 1: User, 2: Kitchen}
     */
    private function cook(KitchenStatus $status = KitchenStatus::Approved): array
    {
        $token = $this->tokenFor('+963944000020');
        $user = User::query()->where('phone', '+963944000020')->firstOrFail();
        UserRole::query()->create([
            'user_id' => $user->id,
            'role' => AppRole::Cook,
        ]);

        return [$token, $user, $this->kitchenFor($user, $status)];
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

    private function kitchenFor(User $owner, KitchenStatus $status): Kitchen
    {
        $city = City::query()->create([
            'name_ar' => 'دمشق',
            'is_active' => true,
        ]);

        return Kitchen::query()->create([
            'owner_id' => $owner->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => $status,
        ]);
    }
}
