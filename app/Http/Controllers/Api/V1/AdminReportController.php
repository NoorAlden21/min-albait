<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DisputeStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateReportRequest;
use App\Http\Resources\ReportResource;
use App\Models\Dispute;
use App\Models\User;
use App\Reports\ReviewReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate([
            'status' => ['sometimes', Rule::enum(DisputeStatus::class)],
        ])['status'] ?? null;

        $reports = Dispute::query()
            ->when(is_string($status), fn ($query) => $query->where('status', $status))
            ->with(['order', 'categoryRecord', 'raiser'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $reports
                ->map(fn (Dispute $report): array => (new ReportResource($report))->forAdmin()->resolve())
                ->all(),
        ]);
    }

    public function show(string $publicId): ReportResource
    {
        return (new ReportResource($this->report($publicId)))->forAdmin();
    }

    public function update(UpdateReportRequest $request, string $publicId, ReviewReport $reports): ReportResource
    {
        $payload = [
            'status' => $request->validated('status'),
            'resolution' => $request->validated('resolution'),
        ];

        if ($request->exists('refund_amount')) {
            $payload['refund_amount'] = $request->integer('refund_amount');
        }

        $report = $reports->update($this->admin($request), $this->report($publicId), $payload);

        return (new ReportResource($report))->forAdmin();
    }

    private function report(string $publicId): Dispute
    {
        $report = Dispute::query()
            ->where('public_id', $publicId)
            ->with(['order', 'categoryRecord', 'raiser'])
            ->first();

        if ($report === null) {
            throw new ApiException(404, 'report_not_found', 'البلاغ غير موجود.');
        }

        return $report;
    }

    private function admin(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }
}
