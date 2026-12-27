<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportCategoryResource extends JsonResource
{
    public static $wrap = null;

    private bool $withStatus = false;

    public function withStatus(): static
    {
        $this->withStatus = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name_ar' => $this->name_ar,
            'sort_order' => $this->sort_order,
            'is_active' => $this->when($this->withStatus, $this->is_active),
        ];
    }
}
