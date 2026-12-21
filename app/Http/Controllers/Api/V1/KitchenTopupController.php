<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreKitchenTopupRequest;
use App\Http\Resources\WalletTopupResource;
use App\Menu\ApprovedKitchen;
use App\Models\User;
use App\Models\WalletTopup;
use App\Wallets\RequestWalletTopup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KitchenTopupController extends Controller
{
    public function index(Request $request, ApprovedKitchen $kitchens): JsonResponse
    {
        $kitchen = $kitchens->for($this->cook($request), 'لا يمكن عرض طلبات التعبئة قبل اعتماد المطبخ.');
        $topups = WalletTopup::query()
            ->where('kitchen_id', $kitchen->id)
            ->with(['wallet', 'paymentMethod'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => WalletTopupResource::collection($topups)->resolve(),
        ]);
    }

    public function show(Request $request, string $publicId, ApprovedKitchen $kitchens): WalletTopupResource
    {
        $kitchen = $kitchens->for($this->cook($request), 'لا يمكن عرض طلبات التعبئة قبل اعتماد المطبخ.');
        $topup = WalletTopup::query()
            ->where('kitchen_id', $kitchen->id)
            ->where('public_id', $publicId)
            ->with(['wallet', 'paymentMethod'])
            ->first();

        if ($topup === null) {
            throw new ApiException(404, 'topup_not_found', 'طلب التعبئة غير موجود.');
        }

        return new WalletTopupResource($topup);
    }

    public function store(StoreKitchenTopupRequest $request, RequestWalletTopup $topups): JsonResponse
    {
        $topup = $topups->create(
            $this->cook($request),
            $request->validated('method'),
            $request->validated('reference'),
        );

        return (new WalletTopupResource($topup))->response()->setStatusCode(201);
    }

    private function cook(Request $request): User
    {
        $cook = $request->user();

        if (! $cook instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $cook;
    }
}
