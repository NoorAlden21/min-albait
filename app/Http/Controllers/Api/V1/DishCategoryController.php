<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DishCategoryResource;
use App\Models\DishCategory;
use Illuminate\Http\JsonResponse;

class DishCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = DishCategory::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => DishCategoryResource::collection($categories)->resolve(),
        ]);
    }
}
