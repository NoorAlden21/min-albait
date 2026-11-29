<?php

namespace App\Auth;

use App\Enums\AppRole;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserRole;

class GrantRole
{
    public function grant(?User $actor, User $target, AppRole $role): void
    {
        $this->assertAssignable($role);
        $this->assertActive($target);

        $exists = UserRole::query()
            ->where('user_id', $target->id)
            ->where('role', $role->value)
            ->exists();

        if ($exists) {
            return;
        }

        UserRole::query()->create([
            'user_id' => $target->id,
            'role' => $role,
            'granted_at' => now(),
        ]);

        $this->audit($actor, $target, 'role.granted', $role);
    }

    public function revoke(User $actor, User $target, AppRole $role): void
    {
        $this->assertAssignable($role);
        $this->assertActive($target);

        $holdsRole = UserRole::query()
            ->where('user_id', $target->id)
            ->where('role', $role->value)
            ->exists();

        if ($role === AppRole::Admin && $holdsRole && $this->activeAdminCount() <= 1) {
            throw new ApiException(409, 'last_admin', 'لا يمكن إزالة آخر مشرف.');
        }

        if (! $holdsRole) {
            return;
        }

        UserRole::query()
            ->where('user_id', $target->id)
            ->where('role', $role->value)
            ->delete();

        $this->audit($actor, $target, 'role.revoked', $role);
    }

    private function assertAssignable(AppRole $role): void
    {
        if ($role === AppRole::Customer) {
            throw new ApiException(422, 'role_invalid', 'لا يمكن منح هذا الدور.');
        }
    }

    private function assertActive(User $target): void
    {
        if (! $target->is_active) {
            throw new ApiException(403, 'account_disabled', 'هذا الحساب موقوف.');
        }
    }

    private function activeAdminCount(): int
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roleAssignments', function ($query): void {
                $query->where('role', AppRole::Admin->value);
            })
            ->count();
    }

    private function audit(?User $actor, User $target, string $action, AppRole $role): void
    {
        AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => 'users',
            'target_id' => $target->id,
            'new_values' => ['role' => $role->value],
        ]);
    }
}
