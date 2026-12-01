<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCuisineRequest;
use App\Http\Requests\Api\V1\UpdateCuisineRequest;
use App\Http\Resources\CuisineResource;
use App\Models\Cuisine;
use Illuminate\Http\JsonResponse;

class AdminCuisineController extends Controller
{
    public function store(StoreCuisineRequest $request): JsonResponse
    {
        $cuisine = Cuisine::query()->create([
            'name_ar' => $request->validated('name_ar'),
            'name_en' => $request->validated('name_en'),
        ]);

        return (new CuisineResource($cuisine))->response()->setStatusCode(201);
    }

    public function update(UpdateCuisineRequest $request, string $publicId): CuisineResource
    {
        $cuisine = $this->cuisine($publicId);
        $cuisine->fill($request->safe()->only(['name_ar', 'name_en']));
        $cuisine->save();

        return new CuisineResource($cuisine);
    }

    private function cuisine(string $publicId): Cuisine
    {
        $cuisine = Cuisine::query()->where('public_id', $publicId)->first();

        if ($cuisine === null) {
            throw new ApiException(404, 'cuisine_unavailable', 'نوع الطعام غير متاح.');
        }

        return $cuisine;
    }
}
