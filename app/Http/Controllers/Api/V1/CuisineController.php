<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CuisineResource;
use App\Models\Cuisine;
use Illuminate\Http\JsonResponse;

class CuisineController extends Controller
{
    public function index(): JsonResponse
    {
        $cuisines = Cuisine::query()
            ->orderBy('name_ar')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => CuisineResource::collection($cuisines)->resolve(),
        ]);
    }
}
