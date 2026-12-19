<?php

namespace App\Images;

use App\Models\Dish;
use Illuminate\Http\Request;
use Throwable;

class DishPhoto
{
    public function __construct(private StoredImage $images) {}

    /**
     * Decode a photo before the dish is saved. An invalid image throws and nothing is written.
     *
     * @return array{present: false}|array{present: true, bytes: ?string}
     */
    public function prepare(Request $request): array
    {
        if (! $request->exists('photo')) {
            return ['present' => false];
        }

        return [
            'present' => true,
            'bytes' => $this->images->bytes($request->input('photo'), 'photo'),
        ];
    }

    public function apply(Dish $dish, ?string $bytes): Dish
    {
        $path = null;
        $previous = $dish->image_url;

        try {
            if (is_string($bytes)) {
                $path = $this->images->store('dishes/'.$dish->public_id, $bytes);
            }

            $dish->image_url = $path;
            $dish->save();
        } catch (Throwable $exception) {
            $this->images->delete($path);

            throw $exception;
        }

        if ($previous !== $path) {
            $this->images->deleteUnreferenced($previous);
        }

        return $dish;
    }
}
