<?php

namespace App\Reports;

use App\Enums\DisputeStatus;
use App\Exceptions\ApiException;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewReport
{
    /**
     * @param  array{status: string, resolution: ?string, refund_amount?: int}  $payload
     */
    public function update(User $admin, Dispute $report, array $payload): Dispute
    {
        return DB::transaction(function () use ($admin, $report, $payload): Dispute {
            $locked = Dispute::query()->whereKey($report->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new ApiException(404, 'report_not_found', 'البلاغ غير موجود.');
            }

            $next = DisputeStatus::from($payload['status']);

            if ($locked->status === $next) {
                return $locked->load(['order', 'categoryRecord', 'raiser']);
            }

            if (in_array($locked->status, [DisputeStatus::Resolved, DisputeStatus::Rejected], true)) {
                throw new ApiException(409, 'report_closed', 'هذا البلاغ مغلق.');
            }

            $allowed = match ($locked->status) {
                DisputeStatus::Open => [DisputeStatus::Investigating, DisputeStatus::Resolved, DisputeStatus::Rejected],
                DisputeStatus::Investigating => [DisputeStatus::Resolved, DisputeStatus::Rejected],
                default => [],
            };

            if (! in_array($next, $allowed, true)) {
                throw new ApiException(409, 'report_status_invalid', 'لا يمكن تغيير حالة البلاغ.');
            }

            $resolution = $payload['resolution'] ?? $locked->resolution;

            if (is_string($resolution) && trim($resolution) === '') {
                $resolution = null;
            }

            $locked->status = $next;
            $locked->resolution = $resolution;

            if (array_key_exists('refund_amount', $payload)) {
                $locked->refund_amount = $payload['refund_amount'];
            }

            if (in_array($next, [DisputeStatus::Resolved, DisputeStatus::Rejected], true)) {
                $locked->resolved_by = $admin->id;
                $locked->resolved_at = now();
            }

            $locked->save();

            return $locked->load(['order', 'categoryRecord', 'raiser']);
        });
    }
}
