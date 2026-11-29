<?php

namespace App\Http\Resources;

use App\Enums\AppRole;
use App\Models\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'phone' => $this->phone,
            'name' => $this->name,
            'locale' => $this->locale,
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
        ];
    }
}
