<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeliveryFeeTierResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'min_km' => $this->min_km,
            'max_km' => $this->max_km,
            'fee' => $this->fee,
            'is_active' => $this->is_active,
        ];
    }
}
