<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentMethodResource extends JsonResource
{
    public static $wrap = null;

    private bool $includeStatus = false;

    public function withStatus(): static
    {
        $this->includeStatus = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'code' => $this->code,
            'name_ar' => $this->name_ar,
            'recipient_name' => $this->recipient_name,
            'account_code' => $this->account_code,
            'instructions_ar' => $this->instructions_ar,
            'logo_url' => $this->logo_url,
            'qr_url' => $this->qr_url,
            'is_active' => $this->when($this->includeStatus, $this->is_active),
            'sort_order' => $this->sort_order,
        ];
    }
}
