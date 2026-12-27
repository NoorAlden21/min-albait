<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    public static $wrap = null;

    private bool $forAdmin = false;

    public function forAdmin(): static
    {
        $this->forAdmin = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'order_id' => $this->order?->public_id,
            'order_number' => $this->order?->order_number,
            'category_id' => $this->categoryRecord?->public_id,
            'category' => $this->category,
            'description' => $this->description,
            'status' => $this->status->value,
            'resolution' => $this->resolution,
            'refund_amount' => $this->refund_amount,
            'created_at' => $this->created_at?->toJSON(),
            'resolved_at' => $this->resolved_at?->toJSON(),
            'customer' => $this->when($this->forAdmin, fn (): array => [
                'public_id' => $this->raiser?->public_id,
                'name' => $this->raiser?->name,
                'phone' => $this->raiser?->phone,
            ]),
        ];
    }
}
