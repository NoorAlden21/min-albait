<?php

namespace App\Http\Resources;

use App\Enums\KitchenStatus;
use App\Images\PublicImage;
use App\Models\KitchenVerification;
use App\Models\KitchenWallet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminKitchenResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $wallet = $this->wallet;

        return [
            'public_id' => $this->public_id,
            'name_ar' => $this->name_ar,
            'bio_ar' => $this->bio_ar,
            'status' => $this->status->value,
            'is_open_now' => $this->is_open_now,
            'accepts_preorders' => $this->accepts_preorders,
            'delivery_mode' => $this->delivery_mode->value,
            'menu_photo_uploads' => $this->status === KitchenStatus::Approved,
            'cover_url' => PublicImage::url($this->cover_path),
            'portrait_url' => PublicImage::url($this->portrait_path),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'city' => new CityResource($this->city),
            'cuisines' => CuisineResource::collection($this->cuisines->sortBy('name_ar')->values())->resolve(),
            'review' => $this->review(),
            'owner' => $this->whenLoaded('owner', fn (): array => [
                'public_id' => $this->owner->public_id,
                'phone' => $this->owner->phone,
                'name' => $this->owner->name,
            ]),
            'wallet' => $wallet instanceof KitchenWallet ? [
                'balance' => $wallet->balance,
                'currency' => $wallet->currency,
            ] : null,
            'orders_count' => $this->when(isset($this->orders_count), (int) $this->orders_count),
        ];
    }

    /**
     * @return array{result: string, notes: ?string}|null
     */
    private function review(): ?array
    {
        $review = $this->latestVerification;

        if (! $review instanceof KitchenVerification) {
            return null;
        }

        return [
            'result' => $review->result->value,
            'notes' => $review->notes,
        ];
    }
}
