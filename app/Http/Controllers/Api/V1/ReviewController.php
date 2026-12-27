<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\User;
use App\Reviews\ListKitchenReviews;
use App\Reviews\SubmitReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function kitchen(Request $request, string $publicId, ListKitchenReviews $reviews): JsonResponse
    {
        $filters = $request->validate([
            'stars' => ['sometimes', 'integer', Rule::in([1, 2, 3, 4, 5])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $listFilters = [
            'page' => isset($filters['page']) ? (int) $filters['page'] : 1,
            'per_page' => isset($filters['per_page']) ? (int) $filters['per_page'] : 20,
        ];

        if (isset($filters['stars'])) {
            $listFilters['stars'] = (int) $filters['stars'];
        }

        $result = $reviews->list($this->user($request), $publicId, $listFilters);

        $page = $result['reviews'];

        return response()->json([
            'rating_avg' => $result['rating_avg'],
            'rating_count' => $result['rating_count'],
            'stars' => $result['stars'],
            'data' => ReviewResource::collection($page->getCollection())->resolve(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(StoreReviewRequest $request, string $publicId, SubmitReview $reviews): JsonResponse
    {
        $comment = $request->validated('comment');

        $review = $reviews->submit($this->user($request), $publicId, [
            'rating' => (int) $request->validated('rating'),
            'comment' => is_string($comment) ? $comment : null,
        ]);

        return (new ReviewResource($review))->response()->setStatusCode(201);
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
