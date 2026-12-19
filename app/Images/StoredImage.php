<?php

namespace App\Images;

use App\Exceptions\ApiException;
use App\Models\OrderItem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StoredImage
{
    private const int MaxBytes = 1_500_000;

    private const int MaxEdge = 2048;

    public function bytes(mixed $dataUrl, string $field): ?string
    {
        if ($dataUrl === null || $dataUrl === '') {
            return null;
        }

        if (! is_string($dataUrl) || ! preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=\r\n]+)$#', $dataUrl, $matches)) {
            throw $this->invalid($field);
        }

        $binary = base64_decode(str_replace(["\r", "\n"], '', $matches[1]), true);

        if (! is_string($binary) || $binary === '' || ! str_starts_with($binary, "\xFF\xD8\xFF")) {
            throw $this->invalid($field);
        }

        if (strlen($binary) > self::MaxBytes) {
            throw new ApiException(413, 'photo_too_large', 'الصورة كبيرة جداً.');
        }

        if (class_exists(\finfo::class)) {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);

            if ($mime !== 'image/jpeg') {
                throw $this->invalid($field);
            }
        }

        if (function_exists('getimagesizefromstring')) {
            $size = @getimagesizefromstring($binary);

            if (! is_array($size) || ($size[0] ?? 0) < 1 || ($size[1] ?? 0) < 1 || max($size[0], $size[1]) > self::MaxEdge) {
                throw $this->invalid($field);
            }
        }

        return $binary;
    }

    public function store(string $directory, string $binary): string
    {
        $path = trim($directory, '/').'/'.Str::uuid()->toString().'.jpg';
        Storage::disk('images')->put($path, $binary);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        Storage::disk('images')->delete($path);
    }

    public function deleteUnreferenced(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        if (OrderItem::query()->where('image_path', $path)->exists()) {
            return;
        }

        $this->delete($path);
    }

    private function invalid(string $field): ApiException
    {
        $message = match ($field) {
            'cover' => 'صورة الغلاف غير صالحة، جرّب صورة تانية.',
            'portrait' => 'الصورة الشخصية غير صالحة، جرّب صورة تانية.',
            default => 'الصورة غير صالحة، جرّب صورة تانية.',
        };

        return new ApiException(422, 'invalid_photo', $message);
    }
}
