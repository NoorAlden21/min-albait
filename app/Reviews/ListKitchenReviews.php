<?php

namespace App\Reviews;

use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Models\Kitchen;
use App\Models\Review;
use App\Models\User;
use App\Orders\QuoteDelivery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ListKitchenReviews
{
    public function __construct(private QuoteDelivery $quotes) {}

    /**
     * @param  array{stars?: int|null, page?: int|null, per_page?: int|null}  $filters
     * @return array{rating_avg: string, rating_count: int, reviews: LengthAwarePaginator<int, Review>, stars: array<string, int>}
     */
    public function list(User $customer, string $publicId, array $filters): array
    {
        $kitchen = Kitchen::query()
            ->where('public_id', $publicId)
            ->where('status', KitchenStatus::Approved)
            ->first();

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        $address = $this->quotes->defaultAddress($customer);

        if ($kitchen->city_id !== $address->city_id || ! $this->quotes->withinRange($kitchen, $address)) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        $visible = Review::query()
            ->where('kitchen_id', $kitchen->id)
            ->where('is_visible', true);

        $reviews = (clone $visible)
            ->with('customer')
            ->when(
                isset($filters['stars']) && is_int($filters['stars']),
                fn (Builder $query): Builder => $query->where('rating', $filters['stars']),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(
                perPage: $filters['per_page'] ?? 20,
                page: $filters['page'] ?? 1,
            );

        $stats = (clone $visible)
            ->toBase()
            ->selectRaw('COUNT(*) as rating_count, COALESCE(ROUND(AVG(rating)::numeric, 2), 0) as rating_avg')
            ->first();

        return [
            'rating_avg' => number_format((float) ($stats->rating_avg ?? 0), 2, '.', ''),
            'rating_count' => (int) ($stats->rating_count ?? 0),
            'reviews' => $reviews,
            'stars' => $this->histogram($visible),
        ];
    }

    /**
     * @param  Builder<Review>  $visible
     * @return array<string, int>
     */
    private function histogram(Builder $visible): array
    {
        $counts = (clone $visible)
            ->toBase()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $stars = [];

        foreach ([5, 4, 3, 2, 1] as $rating) {
            $stars[(string) $rating] = (int) ($counts[$rating] ?? $counts[(string) $rating] ?? 0);
        }

        return $stars;
    }
}
