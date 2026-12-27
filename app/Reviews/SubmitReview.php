<?php

namespace App\Reviews;

use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class SubmitReview
{
    /**
     * @param  array{rating: int, comment: ?string}  $payload
     */
    public function submit(User $customer, string $publicId, array $payload): Review
    {
        return DB::transaction(function () use ($customer, $publicId, $payload): Review {
            $order = Order::query()
                ->where('public_id', $publicId)
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
            }

            if ($order->status !== OrderStatus::Delivered) {
                throw new ApiException(409, 'order_not_delivered', 'يمكن تقييم الطلب بعد التوصيل.');
            }

            $existing = Review::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($existing !== null) {
                throw new ApiException(409, 'review_exists', 'تم تقييم هذا الطلب مسبقاً.');
            }

            $comment = $payload['comment'] ?? null;

            if (is_string($comment) && trim($comment) === '') {
                $comment = null;
            }

            try {
                $review = Review::query()->create([
                    'order_id' => $order->id,
                    'customer_id' => $order->customer_id,
                    'kitchen_id' => $order->kitchen_id,
                    'rating' => $payload['rating'],
                    'comment' => $comment,
                    'is_visible' => true,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ApiException(409, 'review_exists', 'تم تقييم هذا الطلب مسبقاً.');
            }

            $this->refreshKitchenRating($order->kitchen_id);

            return $review->load('customer');
        });
    }

    private function refreshKitchenRating(int $kitchenId): void
    {
        $kitchen = Kitchen::query()->whereKey($kitchenId)->lockForUpdate()->first();

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        $stats = Review::query()
            ->where('kitchen_id', $kitchenId)
            ->where('is_visible', true)
            ->toBase()
            ->selectRaw('COUNT(*) as rating_count, COALESCE(ROUND(AVG(rating)::numeric, 2), 0) as rating_avg')
            ->first();

        $kitchen->rating_count = (int) ($stats->rating_count ?? 0);
        $kitchen->rating_avg = number_format((float) ($stats->rating_avg ?? 0), 2, '.', '');
        $kitchen->save();
    }
}
