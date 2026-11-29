<?php

namespace App\Http\Middleware;

use App\Enums\AppRole;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        foreach ($roles as $role) {
            $appRole = AppRole::tryFrom($role);

            if ($appRole !== null && $user !== null && $user->hasRole($appRole)) {
                return $next($request);
            }
        }

        throw new ApiException(403, 'role_forbidden', 'لا تملك الصلاحية لهذا الإجراء.');
    }
}
