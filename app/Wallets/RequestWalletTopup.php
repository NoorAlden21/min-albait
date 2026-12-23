<?php

namespace App\Wallets;

use App\Enums\TopupStatus;
use App\Events\WalletTopupRequested;
use App\Exceptions\ApiException;
use App\Menu\ApprovedKitchen;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\WalletTopup;
use Illuminate\Database\QueryException;

class RequestWalletTopup
{
    public function __construct(private ApprovedKitchen $kitchens) {}

    public function create(User $cook, string $code, string $reference): WalletTopup
    {
        $kitchen = $this->kitchens->for($cook, 'لا يمكن طلب التعبئة قبل اعتماد المطبخ.');
        $method = PaymentMethod::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->first();

        if ($method === null) {
            throw new ApiException(422, 'payment_method_unavailable', 'طريقة الدفع غير متاحة.');
        }

        try {
            $topup = WalletTopup::query()->create([
                'kitchen_id' => $kitchen->id,
                'method' => $method->code,
                'reference' => $reference,
                'status' => TopupStatus::Pending,
            ]);
        } catch (QueryException $exception) {
            $this->rethrowTakenReference($exception);
        }

        WalletTopupRequested::dispatch($topup);

        return $topup->load(['wallet', 'paymentMethod']);
    }

    private function rethrowTakenReference(QueryException $exception): never
    {
        if (($exception->errorInfo[0] ?? null) === '23505' && str_contains($exception->getMessage(), 'wallet_topups_open_reference_unique')) {
            throw new ApiException(409, 'topup_reference_taken', 'مرجع التعبئة مستخدم.');
        }

        throw $exception;
    }
}
