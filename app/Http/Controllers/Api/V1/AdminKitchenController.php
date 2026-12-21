<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectKitchenRequest;
use App\Http\Requests\Api\V1\StoreWalletTopupRequest;
use App\Http\Resources\KitchenResource;
use App\Http\Resources\WalletTopupResource;
use App\Kitchens\ReviewKitchen;
use App\Models\Kitchen;
use App\Models\User;
use App\Wallets\CreditWallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminKitchenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate([
            'status' => ['sometimes', Rule::enum(KitchenStatus::class)],
        ])['status'] ?? KitchenStatus::Pending->value;

        $kitchens = Kitchen::query()
            ->where('status', $status)
            ->with(['city', 'latestVerification', 'owner', 'cuisines'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => KitchenResource::collection($kitchens)->resolve(),
        ]);
    }

    public function approve(Request $request, string $publicId, ReviewKitchen $reviews): KitchenResource
    {
        $kitchen = $reviews->approve($request->user(), $this->kitchen($publicId));

        return $this->resource($kitchen);
    }

    public function reject(RejectKitchenRequest $request, string $publicId, ReviewKitchen $reviews): KitchenResource
    {
        $kitchen = $reviews->reject($request->user(), $this->kitchen($publicId), $request->validated('notes'));

        return $this->resource($kitchen);
    }

    public function topup(StoreWalletTopupRequest $request, string $publicId, CreditWallet $credits): JsonResponse
    {
        $topup = $credits->credit($this->admin($request), $this->kitchen($publicId), [
            'amount' => $request->validated('amount'),
            'method' => $request->validated('method'),
            'reference' => $request->validated('reference'),
        ]);
        $topup->load(['wallet', 'paymentMethod']);

        return (new WalletTopupResource($topup))->response()->setStatusCode(201);
    }

    private function kitchen(string $publicId): Kitchen
    {
        $kitchen = Kitchen::query()->where('public_id', $publicId)->first();

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $kitchen;
    }

    private function resource(Kitchen $kitchen): KitchenResource
    {
        $kitchen->unsetRelation('city');
        $kitchen->unsetRelation('latestVerification');
        $kitchen->unsetRelation('owner');
        $kitchen->load(['city', 'latestVerification', 'owner', 'cuisines']);

        return new KitchenResource($kitchen);
    }

    private function admin(Request $request): User
    {
        $admin = $request->user();

        if (! $admin instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $admin;
    }
}
