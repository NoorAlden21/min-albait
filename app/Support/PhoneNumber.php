<?php

namespace App\Support;

use App\Exceptions\InvalidPhoneNumber;

final class PhoneNumber
{
    public static function normalize(string $input): string
    {
        $phone = Digits::toWestern($input);
        $phone = preg_replace('/[\s\-\(\)]/u', '', trim($phone)) ?? '';

        if (str_starts_with($phone, '+')) {
            return self::e164($phone);
        }

        if (str_starts_with($phone, '00')) {
            return self::e164('+'.substr($phone, 2));
        }

        if (preg_match('/^09\d{8}$/', $phone) === 1) {
            return '+963'.substr($phone, 1);
        }

        if (preg_match('/^9\d{8}$/', $phone) === 1) {
            return '+963'.$phone;
        }

        if (preg_match('/^[1-9]\d{7,14}$/', $phone) === 1) {
            return self::e164('+'.$phone);
        }

        throw new InvalidPhoneNumber('رقم الهاتف غير صالح.');
    }

    public static function forEvolution(string $e164): string
    {
        return ltrim(self::normalize($e164), '+');
    }

    private static function e164(string $phone): string
    {
        if (preg_match('/^\+[1-9]\d{7,14}$/', $phone) !== 1) {
            throw new InvalidPhoneNumber('رقم الهاتف غير صالح.');
        }

        return $phone;
    }
}
