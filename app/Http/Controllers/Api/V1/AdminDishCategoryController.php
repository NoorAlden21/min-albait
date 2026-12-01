<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDishCategoryRequest;
use App\Http\Requests\Api\V1\UpdateDishCategoryRequest;
use App\Http\Resources\DishCategoryResource;
use App\Models\DishCategory;
use Illuminate\Http\JsonResponse;

class AdminDishCategoryController extends Controller
{
    public function store(StoreDishCategoryRequest $request): JsonResponse
    {
        $category = DishCategory::query()->create([
            'name_ar' => $request->validated('name_ar'),
            'sort_order' => $request->validated('sort_order', 0),
        ]);

        return (new DishCategoryResource($category))->response()->setStatusCode(201);
    }

    public function update(UpdateDishCategoryRequest $request, string $publicId): DishCategoryResource
    {
        $category = $this->category($publicId);
        $category->fill($request->safe()->only(['name_ar', 'sort_order']));
        $category->save();

        return new DishCategoryResource($category);
    }

    private function category(string $publicId): DishCategory
    {
        $category = DishCategory::query()->where('public_id', $publicId)->first();

        if ($category === null) {
            throw new ApiException(404, 'category_unavailable', 'التصنيف غير متاح.');
        }

        return $category;
    }
}
