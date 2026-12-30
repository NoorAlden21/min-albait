<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AcceptOrderRequest;
use App\Http\Requests\Api\V1\AdvanceOrderRequest;
use App\Http\Requests\Api\V1\CancelOrderRequest;
use App\Http\Requests\Api\V1\PlaceOrderRequest;
use App\Http\Requests\Api\V1\RejectOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use App\Orders\CookOrder;
use App\Orders\PlaceOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function store(PlaceOrderRequest $request, PlaceOrder $orders): JsonResponse
    {
        $result = $orders->place($this->user($request), [
            'client_request_id' => $request->validated('client_request_id'),
            'kitchen_id' => $request->validated('kitchen_id'),
            'address_id' => $request->validated('address_id'),
            'customer_notes' => $request->validated('customer_notes'),
            'scheduled_for' => $request->validated('scheduled_for'),
            'items' => $request->validated('items'),
        ]);

        return $this->resource($result['order'])
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $this->user($request)->orders()
            ->with(['items.dish', 'kitchen', 'delivery', 'review', 'latestReport'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => OrderResource::collection($orders)->resolve(),
        ]);
    }

    public function show(Request $request, string $publicId): OrderResource
    {
        $order = $this->user($request)->orders()
            ->with(['items.dish', 'kitchen', 'delivery', 'review', 'latestReport'])
            ->where('public_id', $publicId)
            ->first();

        if ($order === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return new OrderResource($order);
    }

    public function cancel(CancelOrderRequest $request, string $publicId, CookOrder $orders): OrderResource
    {
        return $this->resource($orders->cancel(
            $this->user($request),
            $publicId,
            $request->validated('reason'),
        ));
    }

    public function kitchen(Request $request): JsonResponse
    {
        $kitchen = $this->cookKitchen($this->user($request));
        $orders = Order::query()
            ->where('kitchen_id', $kitchen->id)
            ->with(['items.dish', 'kitchen', 'delivery', 'customer'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $orders->map(fn (Order $order): array => (new OrderResource($order))->forCook()->resolve())->all(),
        ]);
    }

    public function accept(AcceptOrderRequest $request, string $publicId, CookOrder $orders): OrderResource
    {
        $prepMinutes = $request->validated('prep_minutes');

        return $this->cookResource($orders->accept(
            $this->user($request),
            $publicId,
            is_numeric($prepMinutes) ? (int) $prepMinutes : null,
        ));
    }

    public function reject(RejectOrderRequest $request, string $publicId, CookOrder $orders): OrderResource
    {
        return $this->cookResource($orders->reject(
            $this->user($request),
            $publicId,
            $request->validated('reason'),
        ));
    }

    public function advance(AdvanceOrderRequest $request, string $publicId, CookOrder $orders): OrderResource
    {
        $status = OrderStatus::from($request->validated('status'));

        return $this->cookResource($orders->advance($this->user($request), $publicId, $status));
    }

    private function cookKitchen(User $user): Kitchen
    {
        $kitchen = $user->kitchen;

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        if (! in_array($kitchen->status, [KitchenStatus::Approved, KitchenStatus::Suspended], true)) {
            throw new ApiException(409, 'kitchen_not_approved', 'لا يمكن عرض الطلبات قبل اعتماد المطبخ.');
        }

        return $kitchen;
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }

    private function resource(Order $order): OrderResource
    {
        $order->load(['items.dish', 'kitchen', 'delivery', 'review', 'latestReport']);

        return new OrderResource($order);
    }

    private function cookResource(Order $order): OrderResource
    {
        $order->load(['items.dish', 'kitchen', 'delivery', 'customer']);

        return (new OrderResource($order))->forCook();
    }
}
