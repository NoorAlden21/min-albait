<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalletTopupResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'amount' => $this->money('amount'),
            'method' => $this->method,
            'method_name_ar' => $this->paymentMethod?->name_ar,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'rejection_reason' => $this->rejection_reason,
            'balance' => $this->wallet->balance,
            'created_at' => $this->created_at?->toJSON(),
            'confirmed_at' => $this->confirmed_at?->toJSON(),
            'kitchen' => $this->whenLoaded('kitchen', fn (): array => [
                'public_id' => $this->kitchen->public_id,
                'name_ar' => $this->kitchen->name_ar,
            ]),
        ];
    }

    private function money(string $attribute): ?string
    {
        if ($this->resource->getRawOriginal($attribute) === null) {
            return null;
        }

        return $this->{$attribute};
    }
}
