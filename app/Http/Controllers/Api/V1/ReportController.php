<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReportRequest;
use App\Http\Resources\ReportResource;
use App\Models\Dispute;
use App\Models\User;
use App\Reports\OpenReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function store(StoreReportRequest $request, string $publicId, OpenReport $reports): JsonResponse
    {
        $description = $request->validated('description');

        $report = $reports->open($this->user($request), $publicId, [
            'category_id' => $request->validated('category_id'),
            'description' => is_string($description) ? $description : null,
        ]);

        return (new ReportResource($report))->response()->setStatusCode(201);
    }

    public function index(Request $request): JsonResponse
    {
        $reports = Dispute::query()
            ->where('raised_by', $this->user($request)->id)
            ->with(['order', 'categoryRecord'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => ReportResource::collection($reports)->resolve(),
        ]);
    }

    public function show(Request $request, string $publicId): ReportResource
    {
        $report = Dispute::query()
            ->where('public_id', $publicId)
            ->where('raised_by', $this->user($request)->id)
            ->with(['order', 'categoryRecord'])
            ->first();

        if ($report === null) {
            throw new ApiException(404, 'report_not_found', 'البلاغ غير موجود.');
        }

        return new ReportResource($report);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }
}
