<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReportCategoryRequest;
use App\Http\Requests\Api\V1\UpdateReportCategoryRequest;
use App\Http\Resources\ReportCategoryResource;
use App\Models\ReportCategory;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

class AdminReportCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = ReportCategory::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $categories
                ->map(fn (ReportCategory $category): array => (new ReportCategoryResource($category))->withStatus()->resolve())
                ->all(),
        ]);
    }

    public function store(StoreReportCategoryRequest $request): JsonResponse
    {
        try {
            $category = ReportCategory::query()->create([
                'name_ar' => $request->validated('name_ar'),
                'sort_order' => $request->validated('sort_order', 0),
                'is_active' => $request->exists('is_active') ? $request->boolean('is_active') : true,
            ]);
        } catch (QueryException $exception) {
            $this->rethrowExistingName($exception);
        }

        return (new ReportCategoryResource($category))->withStatus()->response()->setStatusCode(201);
    }

    public function update(UpdateReportCategoryRequest $request, string $publicId): ReportCategoryResource
    {
        $category = $this->category($publicId);
        $category->fill($request->safe()->only(['name_ar', 'sort_order']));

        if ($request->exists('is_active')) {
            $category->is_active = $request->boolean('is_active');
        }

        try {
            $category->save();
        } catch (QueryException $exception) {
            $this->rethrowExistingName($exception);
        }

        return (new ReportCategoryResource($category))->withStatus();
    }

    private function category(string $publicId): ReportCategory
    {
        $category = ReportCategory::query()->where('public_id', $publicId)->first();

        if ($category === null) {
            throw new ApiException(404, 'report_category_unavailable', 'تصنيف البلاغ غير متاح.');
        }

        return $category;
    }

    private function rethrowExistingName(QueryException $exception): never
    {
        if (($exception->errorInfo[0] ?? null) === '23505') {
            throw new ApiException(409, 'report_category_exists', 'تصنيف البلاغ موجود.');
        }

        throw $exception;
    }
}
