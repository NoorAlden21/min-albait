<?php

namespace App\Images;

use App\Models\Kitchen;
use Illuminate\Http\Request;
use Throwable;

class KitchenPhotos
{
    public function __construct(private StoredImage $images) {}

    public function update(Kitchen $kitchen, Request $request): Kitchen
    {
        $cover = $request->exists('cover') ? $this->images->bytes($request->input('cover'), 'cover') : false;
        $portrait = $request->exists('portrait') ? $this->images->bytes($request->input('portrait'), 'portrait') : false;
        $previousCover = $kitchen->cover_path;
        $previousPortrait = $kitchen->portrait_path;
        $written = [];

        try {
            if (is_string($cover)) {
                $written[] = $this->images->store('kitchens/'.$kitchen->public_id, $cover);
                $kitchen->cover_path = $written[array_key_last($written)];
            } elseif ($cover === null) {
                $kitchen->cover_path = null;
            }

            if (is_string($portrait)) {
                $written[] = $this->images->store('kitchens/'.$kitchen->public_id, $portrait);
                $kitchen->portrait_path = $written[array_key_last($written)];
            } elseif ($portrait === null) {
                $kitchen->portrait_path = null;
            }

            $kitchen->save();
        } catch (Throwable $exception) {
            foreach ($written as $path) {
                $this->images->delete($path);
            }

            throw $exception;
        }

        if ($cover !== false && $previousCover !== $kitchen->cover_path) {
            $this->images->delete($previousCover);
        }

        if ($portrait !== false && $previousPortrait !== $kitchen->portrait_path) {
            $this->images->delete($previousPortrait);
        }

        return $kitchen;
    }
}
