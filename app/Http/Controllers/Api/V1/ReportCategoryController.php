<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReportCategoryResource;
use App\Models\ReportCategory;
use Illuminate\Http\JsonResponse;

class ReportCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = ReportCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => ReportCategoryResource::collection($categories)->resolve(),
        ]);
    }
}
