<?php

namespace App\Reports;

use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Events\ReportOpened;
use App\Exceptions\ApiException;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\ReportCategory;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class OpenReport
{
    /**
     * @param  array{category_id: string, description: ?string}  $payload
     */
    public function open(User $customer, string $orderPublicId, array $payload): Dispute
    {
        return DB::transaction(function () use ($customer, $orderPublicId, $payload): Dispute {
            $order = Order::query()
                ->where('public_id', $orderPublicId)
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
            }

            if (! in_array($order->status, OrderStatus::reportable(), true)) {
                throw new ApiException(409, 'order_not_reportable', 'لا يمكن الإبلاغ عن هذا الطلب في هذه الحالة.');
            }

            $open = Dispute::query()
                ->where('order_id', $order->id)
                ->whereIn('status', [DisputeStatus::Open, DisputeStatus::Investigating])
                ->lockForUpdate()
                ->first();

            if ($open !== null) {
                throw new ApiException(409, 'report_exists', 'يوجد بلاغ مفتوح على هذا الطلب.');
            }

            $category = ReportCategory::query()
                ->where('public_id', $payload['category_id'])
                ->where('is_active', true)
                ->first();

            if ($category === null) {
                throw new ApiException(422, 'report_category_unavailable', 'تصنيف البلاغ غير متاح.');
            }

            $description = $payload['description'] ?? null;

            if (is_string($description) && trim($description) === '') {
                $description = null;
            }

            try {
                $report = Dispute::query()->create([
                    'order_id' => $order->id,
                    'raised_by' => $customer->id,
                    'category_id' => $category->id,
                    'category' => $category->name_ar,
                    'description' => $description,
                    'status' => DisputeStatus::Open,
                    'refund_amount' => 0,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ApiException(409, 'report_exists', 'يوجد بلاغ مفتوح على هذا الطلب.');
            }

            ReportOpened::dispatch($report);

            return $report->load(['order', 'categoryRecord']);
        });
    }
}
