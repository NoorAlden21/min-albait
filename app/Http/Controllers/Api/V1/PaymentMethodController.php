<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentMethodResource;
use App\Menu\ApprovedKitchen;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentMethodController extends Controller
{
    public function index(Request $request, ApprovedKitchen $kitchens): JsonResponse
    {
        $kitchens->for($this->cook($request), 'لا يمكن عرض طرق الدفع قبل اعتماد المطبخ.');
        $methods = PaymentMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name_ar')
            ->get();

        return response()->json([
            'data' => PaymentMethodResource::collection($methods)->resolve(),
        ]);
    }

    private function cook(Request $request): User
    {
        $cook = $request->user();

        if (! $cook instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $cook;
    }
}
