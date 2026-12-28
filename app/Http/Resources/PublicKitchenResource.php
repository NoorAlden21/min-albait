<?php

namespace App\Http\Resources;

use App\Images\PublicImage;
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
            'accepts_preorders' => $this->accepts_preorders,
            'has_ready_now' => (bool) $this->has_ready_now,
            'prep_minutes' => $this->prep_minutes === null ? null : (int) $this->prep_minutes,
            'cover_url' => PublicImage::url($this->cover_path),
            'portrait_url' => PublicImage::url($this->portrait_path),
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'delivery_fee' => $this->when(isset($this->delivery_fee), $this->delivery_fee),
            'cook' => [
                'name' => $this->owner?->name,
            ],
            'city' => new CityResource($this->city),
            'cuisines' => CuisineResource::collection($this->cuisines->sortBy('name_ar')->values())->resolve(),
        ];
    }
}
