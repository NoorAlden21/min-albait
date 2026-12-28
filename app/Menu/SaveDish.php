<?php

namespace App\Menu;

use App\Enums\AvailabilityMode;
use App\Exceptions\ApiException;
use App\Models\Dish;
use App\Models\DishCategory;
use App\Models\Kitchen;

class SaveDish
{
    /**
     * @param  array{name_ar: string, description_ar: ?string, price: float|int|string, category_id?: ?string, prep_minutes?: ?int, availability?: string, preorder_lead_hours?: ?int, is_active?: bool}  $attributes
     */
    public function create(Kitchen $kitchen, array $attributes): Dish
    {
        return Dish::query()->create([
            'kitchen_id' => $kitchen->id,
            'category_id' => $this->categoryId($attributes['category_id'] ?? null),
            'name_ar' => $attributes['name_ar'],
            'description_ar' => $attributes['description_ar'],
            'price' => $attributes['price'],
            'prep_minutes' => $attributes['prep_minutes'] ?? null,
            'availability' => $attributes['availability'] ?? AvailabilityMode::Preorder->value,
            'preorder_lead_hours' => $attributes['preorder_lead_hours'] ?? null,
            'is_active' => $attributes['is_active'] ?? true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Dish $dish, array $attributes): Dish
    {
        if (array_key_exists('name_ar', $attributes)) {
            $dish->name_ar = $attributes['name_ar'];
        }

        if (array_key_exists('description_ar', $attributes)) {
            $dish->description_ar = $attributes['description_ar'];
        }

        if (array_key_exists('price', $attributes)) {
            $dish->price = $attributes['price'];
        }

        if (array_key_exists('prep_minutes', $attributes)) {
            $dish->prep_minutes = $attributes['prep_minutes'];
        }

        if (array_key_exists('availability', $attributes)) {
            $dish->availability = AvailabilityMode::from($attributes['availability']);
        }

        if (array_key_exists('preorder_lead_hours', $attributes)) {
            $dish->preorder_lead_hours = $attributes['preorder_lead_hours'];
        }

        if (array_key_exists('category_id', $attributes)) {
            $dish->category_id = $this->categoryId($attributes['category_id']);
        }

        if (array_key_exists('is_active', $attributes)) {
            $dish->is_active = $attributes['is_active'];
        }

        $dish->save();

        return $dish;
    }

    private function categoryId(mixed $publicId): ?int
    {
        if ($publicId === null) {
            return null;
        }

        $category = DishCategory::query()->where('public_id', $publicId)->first();

        if ($category === null) {
            throw new ApiException(422, 'category_unavailable', 'التصنيف غير متاح.');
        }

        return (int) $category->id;
    }
}
