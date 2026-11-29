<?php

namespace App\Auth;

use App\Http\Resources\UserResource;
use App\Models\User;

class IssueApiToken
{
    /**
     * @return array{token: string, token_type: string, user: array<string, mixed>}
     */
    public function issue(User $user, ?string $platform): array
    {
        $name = $platform !== null && $platform !== '' ? $platform : 'api';
        $token = $user->createToken($name);
        $user->load('roleAssignments');

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'user' => UserResource::make($user)->resolve(),
        ];
    }
}
