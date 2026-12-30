<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectKitchenRequest;
use App\Http\Requests\Api\V1\StoreWalletTopupRequest;
use App\Http\Resources\AdminKitchenResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\WalletTopupResource;
use App\Kitchens\ReviewKitchen;
use App\Kitchens\SuspendKitchen;
use App\Models\City;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use App\Orders\ListAdminOrders;
use App\Wallets\CreditWallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminKitchenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(KitchenStatus::class)],
            'city_id' => ['sometimes', 'uuid'],
            'q' => ['sometimes', 'string', 'max:100'],
        ]);

        $kitchens = Kitchen::query()
            ->with(['city', 'latestVerification', 'owner', 'cuisines', 'wallet'])
            ->withCount('orders')
            ->orderByDesc('id');

        if (is_string($filters['status'] ?? null)) {
            $kitchens->where('status', $filters['status']);
        }

        if (is_string($filters['city_id'] ?? null)) {
            $kitchens->where('city_id', $this->city($filters['city_id'])->id);
        }

        if (is_string($filters['q'] ?? null) && $filters['q'] !== '') {
            $kitchens->where('name_ar', 'ilike', '%'.$filters['q'].'%');
        }

        return response()->json([
            'data' => AdminKitchenResource::collection($kitchens->get())->resolve(),
        ]);
    }

    public function show(string $publicId): AdminKitchenResource
    {
        return $this->resource($this->kitchen($publicId));
    }

    public function orders(Request $request, string $publicId, ListAdminOrders $orders): JsonResponse
    {
        $kitchen = $this->kitchen($publicId);

        return response()->json([
            'data' => $orders->query($request, $kitchen)->get()
                ->map(fn (Order $order): array => (new OrderResource($order))->forAdmin()->resolve())
                ->all(),
        ]);
    }

    public function approve(Request $request, string $publicId, ReviewKitchen $reviews): AdminKitchenResource
    {
        $kitchen = $reviews->approve($this->admin($request), $this->kitchen($publicId));

        return $this->resource($kitchen);
    }

    public function reject(RejectKitchenRequest $request, string $publicId, ReviewKitchen $reviews): AdminKitchenResource
    {
        $kitchen = $reviews->reject($this->admin($request), $this->kitchen($publicId), $request->validated('notes'));

        return $this->resource($kitchen);
    }

    public function suspend(Request $request, string $publicId, SuspendKitchen $kitchens): AdminKitchenResource
    {
        $kitchen = $kitchens->suspend($this->admin($request), $this->kitchen($publicId));

        return $this->resource($kitchen);
    }

    public function unsuspend(Request $request, string $publicId, SuspendKitchen $kitchens): AdminKitchenResource
    {
        $kitchen = $kitchens->unsuspend($this->admin($request), $this->kitchen($publicId));

        return $this->resource($kitchen);
    }

    public function topup(StoreWalletTopupRequest $request, string $publicId, CreditWallet $credits): JsonResponse
    {
        $topup = $credits->credit($this->admin($request), $this->kitchen($publicId), [
            'amount' => $request->validated('amount'),
            'method' => $request->validated('method'),
            'reference' => $request->validated('reference'),
        ]);
        $topup->load(['wallet', 'paymentMethod']);

        return (new WalletTopupResource($topup))->response()->setStatusCode(201);
    }

    private function kitchen(string $publicId): Kitchen
    {
        $kitchen = Kitchen::query()->where('public_id', $publicId)->first();

        if ($kitchen === null) {
            throw new ApiException(404, 'kitchen_not_found', 'المطبخ غير موجود.');
        }

        return $kitchen;
    }

    private function city(string $publicId): City
    {
        $city = City::query()->where('public_id', $publicId)->first();

        if ($city === null) {
            throw new ApiException(404, 'city_unavailable', 'المدينة غير متاحة.');
        }

        return $city;
    }

    private function resource(Kitchen $kitchen): AdminKitchenResource
    {
        $kitchen->unsetRelation('city');
        $kitchen->unsetRelation('latestVerification');
        $kitchen->unsetRelation('owner');
        $kitchen->unsetRelation('cuisines');
        $kitchen->unsetRelation('wallet');
        $kitchen->load(['city', 'latestVerification', 'owner', 'cuisines', 'wallet']);
        $kitchen->loadCount('orders');

        return new AdminKitchenResource($kitchen);
    }

    private function admin(Request $request): User
    {
        $admin = $request->user();

        if (! $admin instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $admin;
    }
}
