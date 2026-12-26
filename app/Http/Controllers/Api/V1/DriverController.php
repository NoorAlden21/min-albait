<?php

namespace App\Http\Controllers\Api\V1;

use App\Drivers\SaveDriver;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDriverRequest;
use App\Http\Requests\Api\V1\UpdateDriverRequest;
use App\Http\Resources\DriverResource;
use App\Http\Resources\OrderResource;
use App\Models\Driver;
use App\Models\Order;
use App\Models\User;
use App\Orders\DriverOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DriverController extends Controller
{
    public function show(Request $request): DriverResource
    {
        return $this->resource($this->profile($this->user($request)));
    }

    public function store(StoreDriverRequest $request, SaveDriver $drivers): JsonResponse
    {
        $driver = $drivers->create($this->user($request), [
            'city_id' => $request->validated('city_id'),
            'vehicle_type' => $request->validated('vehicle_type'),
            'max_order_cash' => $request->validated('max_order_cash'),
            'is_online' => $request->boolean('is_online'),
        ]);

        return $this->resource($driver)->response()->setStatusCode(201);
    }

    public function update(UpdateDriverRequest $request, SaveDriver $drivers): DriverResource
    {
        return $this->resource($drivers->update($this->profile($this->user($request)), $request->safe()->only([
            'city_id',
            'vehicle_type',
            'max_order_cash',
            'is_online',
        ])));
    }

    public function orders(Request $request, DriverOrder $orders): JsonResponse
    {
        $user = $this->user($request);

        return response()->json([
            'available' => OrderResource::collection($orders->available($user))->resolve(),
            'active' => OrderResource::collection($orders->active($user))->resolve(),
        ]);
    }

    public function claim(Request $request, string $publicId, DriverOrder $orders): OrderResource
    {
        return $this->orderResource($orders->claim($this->user($request), $publicId));
    }

    public function pickup(Request $request, string $publicId, DriverOrder $orders): OrderResource
    {
        return $this->orderResource($orders->pickup($this->user($request), $publicId));
    }

    public function deliver(Request $request, string $publicId, DriverOrder $orders): OrderResource
    {
        return $this->orderResource($orders->deliver($this->user($request), $publicId));
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }

    private function profile(User $user): Driver
    {
        $driver = $user->driver;

        if ($driver === null) {
            throw new ApiException(404, 'driver_not_found', 'ملف السائق غير موجود.');
        }

        return $driver->load('city');
    }

    private function resource(Driver $driver): DriverResource
    {
        $driver->loadMissing('city');

        return new DriverResource($driver);
    }

    private function orderResource(Order $order): OrderResource
    {
        $order->load(['items', 'kitchen', 'delivery', 'customer']);

        return new OrderResource($order);
    }
}
