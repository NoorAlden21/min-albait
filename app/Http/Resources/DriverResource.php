<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'vehicle_type' => $this->vehicle_type,
            'is_online' => $this->is_online,
            'max_order_cash' => $this->max_order_cash,
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'city' => new CityResource($this->city),
        ];
    }
}
