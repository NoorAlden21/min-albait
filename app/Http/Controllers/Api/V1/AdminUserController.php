<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AppRole;
use App\Exceptions\ApiException;
use App\Exceptions\InvalidPhoneNumber;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'role' => ['sometimes', Rule::enum(AppRole::class)],
            'phone' => ['sometimes', 'string', 'max:30'],
            'q' => ['sometimes', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $users = User::query()
            ->with(['roleAssignments', 'kitchen'])
            ->orderByDesc('id');

        if (is_string($filters['role'] ?? null)) {
            $users->whereHas('roleAssignments', fn (Builder $query) => $query->where('role', $filters['role']));
        }

        if (is_string($filters['phone'] ?? null) && $filters['phone'] !== '') {
            $users->where('phone', $this->phone($filters['phone']));
        }

        if (is_string($filters['q'] ?? null) && $filters['q'] !== '') {
            $term = '%'.$filters['q'].'%';
            $users->where(function (Builder $query) use ($term): void {
                $query->where('name', 'ilike', $term)
                    ->orWhere('phone', 'ilike', $term);
            });
        }

        if (array_key_exists('is_active', $filters)) {
            $users->where('is_active', $request->boolean('is_active'));
        }

        return response()->json([
            'data' => AdminUserResource::collection($users->get())->resolve(),
        ]);
    }

    public function show(string $publicId): AdminUserResource
    {
        $user = User::query()
            ->where('public_id', $publicId)
            ->with(['roleAssignments', 'kitchen'])
            ->first();

        if ($user === null) {
            throw new ApiException(404, 'user_not_found', 'المستخدم غير موجود.');
        }

        return new AdminUserResource($user);
    }

    private function phone(string $input): string
    {
        try {
            return PhoneNumber::normalize($input);
        } catch (InvalidPhoneNumber) {
            throw new ApiException(422, 'phone_invalid', 'رقم الهاتف غير صالح.');
        }
    }
}
