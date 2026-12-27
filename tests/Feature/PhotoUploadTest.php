<?php

namespace Tests\Feature;

use App\Enums\AppRole;
use App\Enums\KitchenStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\DeliveryFeeTier;
use App\Models\Dish;
use App\Models\Kitchen;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\InteractsWithOtp;
use Tests\TestCase;

class PhotoUploadTest extends TestCase
{
    use InteractsWithOtp, RefreshDatabase;

    private const string Jpeg = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAGf/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPwB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwB//9k=';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('images');
    }

    public function test_returns_401_when_updating_kitchen_photos_without_a_token(): void
    {
        $this->patchJson('/api/v1/me/kitchen/photos', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_returns_403_when_a_customer_updates_kitchen_photos(): void
    {
        $token = $this->tokenFor('+963944000001');

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [
            'cover' => $this->jpeg(),
        ])->assertForbidden()
            ->assertJsonPath('code', 'role_forbidden');
    }

    public function test_returns_409_when_the_kitchen_is_not_approved(): void
    {
        [$token] = $this->cook(KitchenStatus::Pending);

        $this->withToken($token)->getJson('/api/v1/me/kitchen')
            ->assertOk()
            ->assertJsonPath('menu_photo_uploads', false)
            ->assertJsonPath('cover_url', null)
            ->assertJsonPath('portrait_url', null);

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [
            'cover' => $this->jpeg(),
        ])->assertConflict()
            ->assertJsonPath('code', 'kitchen_not_approved')
            ->assertJsonPath('message', 'لا يمكن تعديل صور المطبخ قبل اعتماده.');
    }

    public function test_cook_uploads_cover_and_portrait_and_can_delete_the_portrait(): void
    {
        [$token, , $kitchen] = $this->cook();

        $uploaded = $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [
            'cover' => $this->jpeg(),
            'portrait' => $this->jpeg(),
        ])->assertOk()
            ->assertJsonPath('menu_photo_uploads', true)
            ->assertJsonPath('public_id', $kitchen->public_id);

        $coverUrl = $uploaded->json('cover_url');
        $portraitUrl = $uploaded->json('portrait_url');
        $this->assertIsString($coverUrl);
        $this->assertIsString($portraitUrl);
        $this->assertNotSame($coverUrl, $portraitUrl);
        Storage::disk('images')->assertExists((string) $kitchen->fresh()->cover_path);
        Storage::disk('images')->assertExists((string) $kitchen->fresh()->portrait_path);

        $customerToken = $this->customerToken($kitchen);
        $this->feeTier($kitchen);

        $this->withToken($customerToken)->getJson('/api/v1/kitchens')
            ->assertOk()
            ->assertJsonPath('data.0.cover_url', $coverUrl)
            ->assertJsonPath('data.0.portrait_url', $portraitUrl);
        $this->assertArrayNotHasKey('menu_photo_uploads', $this->withToken($customerToken)->getJson('/api/v1/kitchens')->json('data.0'));

        $this->withToken($customerToken)->getJson('/api/v1/kitchens/'.$kitchen->public_id)
            ->assertOk()
            ->assertJsonPath('cover_url', $coverUrl)
            ->assertJsonPath('portrait_url', $portraitUrl);

        $portraitPath = $kitchen->fresh()->portrait_path;

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [
            'portrait' => '',
        ])->assertOk()
            ->assertJsonPath('cover_url', $coverUrl)
            ->assertJsonPath('portrait_url', null);

        Storage::disk('images')->assertExists((string) $kitchen->fresh()->cover_path);
        Storage::disk('images')->assertMissing((string) $portraitPath);
    }

    public function test_rejects_the_whole_kitchen_photo_request_when_one_image_is_invalid(): void
    {
        [$token, , $kitchen] = $this->cook();

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [
            'cover' => $this->jpeg(),
            'portrait' => $this->jpeg(),
        ])->assertOk();

        $coverPath = $kitchen->fresh()->cover_path;
        $portraitPath = $kitchen->fresh()->portrait_path;

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [
            'cover' => $this->jpeg(),
            'portrait' => 'data:image/png;base64,aaaa',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_photo')
            ->assertJsonPath('message', 'الصورة الشخصية غير صالحة، جرّب صورة تانية.');

        $kitchen->refresh();
        $this->assertSame($coverPath, $kitchen->cover_path);
        $this->assertSame($portraitPath, $kitchen->portrait_path);
    }

    public function test_returns_422_when_no_kitchen_photo_field_is_sent(): void
    {
        [$token] = $this->cook();

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cover']);
    }

    public function test_returns_413_when_a_photo_is_too_large(): void
    {
        [$token] = $this->cook();
        $tooLarge = 'data:image/jpeg;base64,'.base64_encode("\xFF\xD8\xFF".str_repeat('A', 1_500_001));

        $this->withToken($token)->patchJson('/api/v1/me/kitchen/photos', [
            'cover' => $tooLarge,
        ])->assertStatus(413)
            ->assertJsonPath('code', 'photo_too_large');
    }

    public function test_cook_adds_a_dish_photo_and_a_price_change_keeps_it(): void
    {
        [$token, , $kitchen] = $this->cook();

        $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 35000,
            'photo' => 'not-a-photo',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_photo');

        $this->assertSame(0, Dish::query()->count());

        $created = $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة مقلية',
            'description_ar' => 'درزينة محشية باللحمة',
            'price' => 35000,
            'prep_minutes' => 30,
            'is_active' => true,
            'photo' => $this->jpeg(),
        ])->assertCreated()
            ->assertJsonPath('price', '35000.00')
            ->assertJsonPath('prep_minutes', 30);

        $imageUrl = $created->json('image_url');
        $this->assertIsString($imageUrl);

        $this->withToken($this->customerToken($kitchen))->getJson('/api/v1/kitchens/'.$kitchen->public_id.'/dishes')
            ->assertOk()
            ->assertJsonPath('data.0.image_url', $imageUrl);

        $this->withToken($token)->getJson('/api/v1/me/dishes')
            ->assertOk()
            ->assertJsonPath('data.0.image_url', $imageUrl);

        $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'price' => 37000,
        ])->assertOk()
            ->assertJsonPath('price', '37000.00')
            ->assertJsonPath('image_url', $imageUrl);

        $replaced = $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'photo' => $this->jpeg(),
        ])->assertOk()
            ->assertJsonPath('price', '37000.00');

        $this->assertIsString($replaced->json('image_url'));
        $this->assertNotSame($imageUrl, $replaced->json('image_url'));

        $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'photo' => '',
        ])->assertOk()
            ->assertJsonPath('image_url', null)
            ->assertJsonPath('price', '37000.00');
    }

    public function test_an_invalid_dish_photo_does_not_change_the_price(): void
    {
        [$token] = $this->cook();
        $created = $this->withToken($token)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
        ])->assertCreated();

        $this->withToken($token)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'price' => 9000,
            'photo' => 'data:image/png;base64,aaaa',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_photo');

        $this->assertSame('8000.00', Dish::query()->firstOrFail()->price);
    }

    public function test_an_order_keeps_the_dish_photo_from_the_moment_it_was_placed(): void
    {
        [$cookToken, , $kitchen] = $this->cook();
        $created = $this->withToken($cookToken)->postJson('/api/v1/me/dishes', [
            'name_ar' => 'كبة',
            'price' => 8000,
            'photo' => $this->jpeg(),
        ])->assertCreated();
        $firstUrl = $created->json('image_url');
        $firstPath = Dish::query()->firstOrFail()->image_url;

        $customer = $this->tokenFor('+963944000001');
        $user = User::query()->where('phone', '+963944000001')->firstOrFail();
        $this->feeTier($kitchen);
        Address::query()->create([
            'user_id' => $user->id,
            'city_id' => $kitchen->city_id,
            'street_text' => 'حي البرامكة',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'is_default' => true,
        ]);

        $order = $this->withToken($customer)->postJson('/api/v1/orders', [
            'client_request_id' => (string) Str::uuid(),
            'kitchen_id' => $kitchen->public_id,
            'items' => [[
                'dish_id' => $created->json('public_id'),
                'quantity' => 1,
            ]],
        ])->assertCreated()
            ->assertJsonPath('items.0.dish_id', $created->json('public_id'))
            ->assertJsonPath('items.0.image_url', $firstUrl)
            ->assertJsonPath('items.0.name_ar', 'كبة');

        $replaced = $this->withToken($cookToken)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'photo' => $this->jpeg(),
        ])->assertOk();

        $this->assertNotSame($firstUrl, $replaced->json('image_url'));
        Storage::disk('images')->assertExists((string) $firstPath);

        $this->withToken($customer)->getJson('/api/v1/me/orders/'.$order->json('public_id'))
            ->assertOk()
            ->assertJsonPath('items.0.image_url', $firstUrl)
            ->assertJsonPath('items.0.dish_id', $created->json('public_id'));

        $this->withToken($cookToken)->patchJson('/api/v1/me/dishes/'.$created->json('public_id'), [
            'photo' => '',
        ])->assertOk()
            ->assertJsonPath('image_url', null);

        Storage::disk('images')->assertExists((string) $firstPath);

        $this->withToken($cookToken)->getJson('/api/v1/me/kitchen/orders')
            ->assertOk()
            ->assertJsonPath('data.0.items.0.image_url', $firstUrl);
    }

    private function jpeg(): string
    {
        return 'data:image/jpeg;base64,'.self::Jpeg;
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
        $city = City::query()->create([
            'name_ar' => 'دمشق',
            'is_active' => true,
        ]);
        $kitchen = Kitchen::query()->create([
            'owner_id' => $user->id,
            'city_id' => $city->id,
            'name_ar' => 'مطبخ نور',
            'latitude' => 33.5138,
            'longitude' => 36.2765,
            'status' => $status,
        ]);

        return [$token, $user, $kitchen];
    }

    private function feeTier(Kitchen $kitchen): void
    {
        DeliveryFeeTier::query()->create([
            'city_id' => $kitchen->city_id,
            'min_km' => 0,
            'max_km' => 8,
            'fee' => 1500,
        ]);
    }
}
