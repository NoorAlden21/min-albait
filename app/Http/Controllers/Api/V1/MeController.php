<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\CloseAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MeController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roleAssignments'));
    }

    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $user->fill($request->safe()->only(['name', 'locale']));
        $user->save();

        return new UserResource($user->load('roleAssignments'));
    }

    public function destroy(Request $request, CloseAccount $closeAccount): Response
    {
        $closeAccount($request->user());

        return response()->noContent();
    }
}
