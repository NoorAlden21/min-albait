<?php

namespace App\Images;

use Illuminate\Support\Facades\Storage;

class PublicImage
{
    public static function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'https://') || str_starts_with($path, 'http://')) {
            return $path;
        }

        return Storage::disk('images')->url($path);
    }
}
