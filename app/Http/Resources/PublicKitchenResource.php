<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicKitchenResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name_ar' => $this->name_ar,
            'bio_ar' => $this->bio_ar,
            'is_open_now' => $this->is_open_now,
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'cook' => [
                'name' => $this->owner?->name,
            ],
            'city' => new CityResource($this->city),
            'cuisines' => CuisineResource::collection($this->cuisines->sortBy('name_ar')->values())->resolve(),
        ];
    }
}
