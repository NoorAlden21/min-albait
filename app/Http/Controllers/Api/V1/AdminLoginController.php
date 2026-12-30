<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\IssueApiToken;
use App\Auth\LoginAdmin;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminLoginRequest;
use Illuminate\Http\JsonResponse;

class AdminLoginController extends Controller
{
    public function store(AdminLoginRequest $request, LoginAdmin $login, IssueApiToken $tokens): JsonResponse
    {
        $user = $login->attempt(
            $request->validated('username'),
            $request->validated('password'),
            (string) $request->ip(),
        );

        return response()->json($tokens->issue($user, 'admin'));
    }
}
