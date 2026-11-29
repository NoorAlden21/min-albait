<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\GrantRole;
use App\Enums\AppRole;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\GrantRoleRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;

class AdminRoleController extends Controller
{
    public function store(GrantRoleRequest $request, string $publicId, GrantRole $roles): UserResource
    {
        $target = $this->user($publicId);
        $roles->grant($request->user(), $target, AppRole::from($request->validated('role')));

        return $this->resource($target);
    }

    public function destroy(Request $request, string $publicId, string $role, GrantRole $roles): UserResource
    {
        $appRole = AppRole::tryFrom($role);

        if ($appRole === null || $appRole === AppRole::Customer) {
            throw new ApiException(422, 'role_invalid', 'لا يمكن منح هذا الدور.');
        }

        $target = $this->user($publicId);
        $roles->revoke($request->user(), $target, $appRole);

        return $this->resource($target);
    }

    private function user(string $publicId): User
    {
        $user = User::query()->where('public_id', $publicId)->first();

        if ($user === null) {
            throw new ApiException(404, 'user_not_found', 'المستخدم غير موجود.');
        }

        return $user;
    }

    private function resource(User $user): UserResource
    {
        $user->unsetRelation('roleAssignments');

        return new UserResource($user->load('roleAssignments'));
    }
}
