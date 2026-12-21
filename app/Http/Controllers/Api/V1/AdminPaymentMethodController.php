<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePaymentMethodRequest;
use App\Http\Requests\Api\V1\UpdatePaymentMethodRequest;
use App\Http\Resources\PaymentMethodResource;
use App\Models\PaymentMethod;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

class AdminPaymentMethodController extends Controller
{
    public function index(): JsonResponse
    {
        $methods = PaymentMethod::query()
            ->orderBy('sort_order')
            ->orderBy('name_ar')
            ->get();

        return response()->json([
            'data' => $methods->map(fn (PaymentMethod $method): array => (new PaymentMethodResource($method))->withStatus()->resolve())->all(),
        ]);
    }

    public function store(StorePaymentMethodRequest $request): JsonResponse
    {
        try {
            $method = PaymentMethod::query()->create([
                'code' => $request->validated('code'),
                'name_ar' => $request->validated('name_ar'),
                'recipient_name' => $request->validated('recipient_name'),
                'account_code' => $request->validated('account_code'),
                'instructions_ar' => $request->validated('instructions_ar'),
                'logo_url' => $request->validated('logo_url'),
                'qr_url' => $request->validated('qr_url'),
                'is_active' => $request->exists('is_active') ? $request->boolean('is_active') : true,
                'sort_order' => $request->validated('sort_order') ?? 0,
            ]);
        } catch (QueryException $exception) {
            $this->rethrowExistingCode($exception);
        }

        return (new PaymentMethodResource($method))->withStatus()->response()->setStatusCode(201);
    }

    public function update(UpdatePaymentMethodRequest $request, string $publicId): PaymentMethodResource
    {
        $method = $this->method($publicId);
        $method->fill($request->safe()->only([
            'name_ar',
            'recipient_name',
            'account_code',
            'instructions_ar',
            'logo_url',
            'qr_url',
            'sort_order',
        ]));

        if ($request->exists('is_active')) {
            $method->is_active = $request->boolean('is_active');
        }

        $method->save();

        return (new PaymentMethodResource($method))->withStatus();
    }

    private function method(string $publicId): PaymentMethod
    {
        $method = PaymentMethod::query()->where('public_id', $publicId)->first();

        if ($method === null) {
            throw new ApiException(404, 'payment_method_unavailable', 'طريقة الدفع غير متاحة.');
        }

        return $method;
    }

    private function rethrowExistingCode(QueryException $exception): never
    {
        if (($exception->errorInfo[0] ?? null) === '23505') {
            throw new ApiException(409, 'payment_method_exists', 'طريقة الدفع موجودة.');
        }

        throw $exception;
    }
}
