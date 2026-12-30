<?php

namespace App\Http\Resources;

use App\Enums\AppRole;
use App\Models\Kitchen;
use App\Models\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminUserResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $kitchen = $this->kitchen;

        return [
            'public_id' => $this->public_id,
            'phone' => $this->phone,
            'name' => $this->name,
            'locale' => $this->locale,
            'is_active' => $this->is_active,
            'roles' => $this->roleAssignments
                ->sortBy(fn (UserRole $role): int => match ($role->role) {
                    AppRole::Customer => 0,
                    AppRole::Cook => 1,
                    AppRole::Driver => 2,
                    AppRole::Support => 3,
                    AppRole::Admin => 4,
                })
                ->map(fn (UserRole $role): string => $role->role->value)
                ->values()
                ->all(),
            'phone_verified_at' => $this->phone_verified_at?->toJSON(),
            'created_at' => $this->created_at?->toJSON(),
            'kitchen' => $kitchen instanceof Kitchen ? [
                'public_id' => $kitchen->public_id,
                'name_ar' => $kitchen->name_ar,
                'status' => $kitchen->status->value,
            ] : null,
        ];
    }
}
