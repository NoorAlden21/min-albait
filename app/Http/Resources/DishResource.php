<?php

namespace App\Http\Resources;

use App\Images\PublicImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DishResource extends JsonResource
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
            'description_ar' => $this->description_ar,
            'price' => $this->price,
            'prep_minutes' => $this->prep_minutes,
            'availability' => $this->availability->value,
            'preorder_lead_hours' => $this->preorder_lead_hours,
            'image_url' => PublicImage::url($this->image_url),
            'is_active' => $this->is_active,
            'category' => $this->category === null ? null : new DishCategoryResource($this->category),
        ];
    }
}
