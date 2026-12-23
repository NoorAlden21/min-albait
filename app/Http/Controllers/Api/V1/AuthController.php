<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\IssueApiToken;
use App\Auth\OtpBroker;
use App\Exceptions\ApiException;
use App\Exceptions\InvalidPhoneNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LogoutRequest;
use App\Http\Requests\Api\V1\StoreOtpRequest;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Models\Device;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function otp(StoreOtpRequest $request, OtpBroker $otp): JsonResponse
    {
        $otp->send($this->phone($request->string('phone')->toString()), (string) $request->ip());

        return response()->json([
            'message' => 'إذا كان الرقم يستطيع استقبال الرسائل، أرسلنا رمز التحقق.',
        ], 202);
    }

    public function verify(VerifyOtpRequest $request, OtpBroker $otp, IssueApiToken $tokens): JsonResponse
    {
        $phone = $this->phone($request->string('phone')->toString());
        $otp->verify($phone, $request->string('code')->toString());

        $user = User::query()->where('phone', $phone)->first();

        if ($user !== null && ! $user->is_active) {
            throw new ApiException(403, 'account_disabled', 'هذا الحساب موقوف.');
        }

        if ($user === null) {
            $user = User::query()->create([
                'phone' => $phone,
                'name' => $request->validated('name'),
                'locale' => $request->validated('locale') ?? 'ar',
                'phone_verified_at' => now(),
            ]);
        } else {
            if ($request->filled('name')) {
                $user->name = $request->string('name')->toString();
            }

            if ($request->filled('locale')) {
                $user->locale = $request->string('locale')->toString();
            }

            if ($user->phone_verified_at === null) {
                $user->phone_verified_at = now();
            }

            $user->save();
        }

        $device = $request->validated('device');
        $platform = is_array($device) ? ($device['platform'] ?? null) : null;

        if (is_array($device) && isset($device['fcm_token'])) {
            Device::query()->updateOrCreate(
                ['user_id' => $user->id, 'fcm_token' => $device['fcm_token']],
                ['platform' => $platform, 'last_seen_at' => now()],
            );
        }

        return response()->json($tokens->issue($user, is_string($platform) ? $platform : null));
    }

    public function logout(LogoutRequest $request): Response
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        $fcmToken = $request->validated('fcm_token');

        if (is_string($fcmToken) && $fcmToken !== '') {
            Device::query()
                ->where('user_id', $user->id)
                ->where('fcm_token', $fcmToken)
                ->delete();
        } else {
            Device::query()->where('user_id', $user->id)->delete();
        }

        return response()->noContent();
    }

    public function logoutAll(Request $request): Response
    {
        $user = $request->user();
        $user->tokens()->delete();
        Device::query()->where('user_id', $user->id)->delete();

        return response()->noContent();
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
