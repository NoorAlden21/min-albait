<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\ChangePhone;
use App\Exceptions\ApiException;
use App\Exceptions\InvalidPhoneNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreNewPhoneRequest;
use App\Http\Requests\Api\V1\VerifyCurrentPhoneRequest;
use App\Http\Requests\Api\V1\VerifyNewPhoneRequest;
use App\Http\Resources\UserResource;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PhoneController extends Controller
{
    public function sendCurrent(Request $request, ChangePhone $changePhone): JsonResponse
    {
        $changePhone->sendCurrent($request->user(), (string) $request->ip());

        return response()->json([
            'message' => 'إذا كان الرقم يستطيع استقبال الرسائل، أرسلنا رمز التحقق.',
        ], 202);
    }

    public function verifyCurrent(VerifyCurrentPhoneRequest $request, ChangePhone $changePhone): JsonResponse
    {
        $changePhone->verifyCurrent($request->user(), $request->string('code')->toString());

        return response()->json([
            'message' => 'تم تأكيد رقمك الحالي.',
        ]);
    }

    public function sendNew(StoreNewPhoneRequest $request, ChangePhone $changePhone): JsonResponse
    {
        $changePhone->sendNew($request->user(), $this->phone($request->string('phone')->toString()), (string) $request->ip());

        return response()->json([
            'message' => 'إذا كان الرقم يستطيع استقبال الرسائل، أرسلنا رمز التحقق.',
        ], 202);
    }

    public function verifyNew(VerifyNewPhoneRequest $request, ChangePhone $changePhone): UserResource
    {
        $user = $changePhone->verifyNew(
            $request->user(),
            $this->phone($request->string('phone')->toString()),
            $request->string('code')->toString(),
        );

        return new UserResource($user->load('roleAssignments'));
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
