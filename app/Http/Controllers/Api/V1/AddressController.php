<?php

namespace App\Http\Controllers\Api\V1;

use App\Addresses\SaveAddress;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAddressRequest;
use App\Http\Requests\Api\V1\UpdateAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $addresses = $this->owner($request)->addresses()
            ->with('city')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => AddressResource::collection($addresses)->resolve(),
        ]);
    }

    public function store(StoreAddressRequest $request, SaveAddress $addresses): JsonResponse
    {
        $address = $addresses->create($this->owner($request), $this->payload($request));

        return $this->resource($address)->response()->setStatusCode(201);
    }

    public function update(UpdateAddressRequest $request, string $publicId, SaveAddress $addresses): AddressResource
    {
        $user = $this->owner($request);

        return $this->resource($addresses->update($user, $this->address($user, $publicId), $request->safe()->only([
            'city_id',
            'street_text',
            'building_notes',
            'label',
            'latitude',
            'longitude',
            'is_default',
        ])));
    }

    public function destroy(Request $request, string $publicId): Response
    {
        $user = $this->owner($request);
        $this->address($user, $publicId)->delete();

        return response()->noContent();
    }

    private function owner(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(401, 'unauthenticated', 'غير مصرح.');
        }

        return $user;
    }

    /**
     * @return array{city_id: string, street_text: string, building_notes: ?string, label: ?string, latitude: float|int|string, longitude: float|int|string, is_default?: bool}
     */
    private function payload(StoreAddressRequest $request): array
    {
        $payload = $request->safe()->only([
            'city_id',
            'street_text',
            'building_notes',
            'label',
            'latitude',
            'longitude',
            'is_default',
        ]);
        $payload['building_notes'] ??= null;
        $payload['label'] ??= null;

        return $payload;
    }

    private function address(User $user, string $publicId): Address
    {
        $address = $user->addresses()->where('public_id', $publicId)->first();

        if ($address === null) {
            throw new ApiException(404, 'address_not_found', 'العنوان غير موجود.');
        }

        return $address;
    }

    private function resource(Address $address): AddressResource
    {
        $address->load('city');

        return new AddressResource($address);
    }
}
