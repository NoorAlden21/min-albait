<?php

namespace App\Http\Resources;

use App\Images\PublicImage;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public static $wrap = null;

    private bool $forCook = false;

    private bool $forAdmin = false;

    public function forCook(): static
    {
        $this->forCook = true;

        return $this;
    }

    public function forAdmin(): static
    {
        $this->forAdmin = true;
        $this->forCook = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'client_request_id' => $this->client_request_id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'order_type' => $this->order_type->value,
            'scheduled_for' => $this->scheduled_for?->toJSON(),
            'delivery_mode' => $this->delivery_mode?->value,
            'payment_method' => $this->payment_method->value,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'kitchen_payable' => $this->kitchen_payable,
            'delivery_fee' => $this->delivery_fee,
            'total' => $this->total,
            'commission_amount' => $this->when($this->forCook, $this->commission_amount),
            'customer_notes' => $this->customer_notes,
            'estimated_ready_at' => $this->estimated_ready_at?->toJSON(),
            'placed_at' => $this->placed_at?->toJSON(),
            'delivered_at' => $this->when($this->forAdmin, $this->delivered_at?->toJSON()),
            'cancelled_at' => $this->when($this->forAdmin, $this->cancelled_at?->toJSON()),
            'delivery' => $this->deliveryPayload(),
            'address' => $this->delivery_address_snapshot,
            'kitchen' => [
                'public_id' => $this->kitchen->public_id,
                'name_ar' => $this->kitchen->name_ar,
            ],
            'items' => $this->items->map(fn (OrderItem $item): array => [
                'dish_id' => $item->dish?->public_id,
                'image_url' => PublicImage::url($item->image_path),
                'name_ar' => $item->dish_name_snapshot,
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'line_total' => $item->line_total,
                'notes' => $item->notes,
            ])->all(),
            'customer' => $this->whenLoaded('customer', fn (): array => [
                'public_id' => $this->customer->public_id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'review' => $this->whenLoaded('review', fn (): ?array => $this->review === null ? null : [
                'public_id' => $this->review->public_id,
                'rating' => $this->review->rating,
                'comment' => $this->review->comment,
                'created_at' => $this->review->created_at?->toJSON(),
            ]),
            'report' => $this->whenLoaded('latestReport', fn (): ?array => $this->latestReport === null ? null : [
                'public_id' => $this->latestReport->public_id,
                'status' => $this->latestReport->status->value,
                'category' => $this->latestReport->category,
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function deliveryPayload(): array
    {
        $payload = [
            'status' => $this->delivery?->status->value,
        ];

        if (! $this->forAdmin) {
            return $payload;
        }

        $driver = $this->delivery?->driver?->user;

        return [
            ...$payload,
            'assigned_at' => $this->delivery?->assigned_at?->toJSON(),
            'picked_up_at' => $this->delivery?->picked_up_at?->toJSON(),
            'delivered_at' => $this->delivery?->delivered_at?->toJSON(),
            'driver' => $driver === null ? null : [
                'public_id' => $driver->public_id,
                'name' => $driver->name,
                'phone' => $driver->phone,
            ],
        ];
    }
}
