<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Orders\ListAdminOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOrderController extends Controller
{
    public function index(Request $request, ListAdminOrders $orders): JsonResponse
    {
        return response()->json([
            'data' => $orders->query($request)->get()
                ->map(fn (Order $order): array => (new OrderResource($order))->forAdmin()->resolve())
                ->all(),
        ]);
    }

    public function show(string $publicId): OrderResource
    {
        $order = Order::query()
            ->where('public_id', $publicId)
            ->with(['items.dish', 'kitchen', 'delivery.driver.user', 'customer', 'review', 'latestReport'])
            ->first();

        if ($order === null) {
            throw new ApiException(404, 'order_not_found', 'الطلب غير موجود.');
        }

        return (new OrderResource($order))->forAdmin();
    }
}
