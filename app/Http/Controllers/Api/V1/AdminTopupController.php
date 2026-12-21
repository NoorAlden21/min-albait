<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TopupStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmWalletTopupRequest;
use App\Http\Requests\Api\V1\RejectWalletTopupRequest;
use App\Http\Resources\WalletTopupResource;
use App\Models\User;
use App\Models\WalletTopup;
use App\Wallets\ReviewWalletTopup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTopupController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate([
            'status' => ['sometimes', Rule::enum(TopupStatus::class)],
        ])['status'] ?? TopupStatus::Pending->value;

        $topups = WalletTopup::query()
            ->where('status', $status)
            ->with(['wallet', 'paymentMethod', 'kitchen'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => WalletTopupResource::collection($topups)->resolve(),
        ]);
    }

    public function confirm(ConfirmWalletTopupRequest $request, string $publicId, ReviewWalletTopup $topups): WalletTopupResource
    {
        $topup = $topups->confirm($this->admin($request), $this->topup($publicId), $request->integer('amount'));

        return new WalletTopupResource($topup);
    }

    public function reject(RejectWalletTopupRequest $request, string $publicId, ReviewWalletTopup $topups): WalletTopupResource
    {
        $topup = $topups->reject($this->topup($publicId), $request->validated('reason'));

        return new WalletTopupResource($topup);
    }

    private function topup(string $publicId): WalletTopup
    {
        $topup = WalletTopup::query()->where('public_id', $publicId)->first();

        if ($topup === null) {
            throw new ApiException(404, 'topup_not_found', 'طلب التعبئة غير موجود.');
        }

        return $topup;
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
