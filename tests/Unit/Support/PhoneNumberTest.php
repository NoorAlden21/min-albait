<?php

namespace Tests\Unit\Support;

use App\Exceptions\InvalidPhoneNumber;
use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    #[DataProvider('validPhones')]
    public function test_normalizes_to_e164(string $input, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
        $this->assertSame(ltrim($expected, '+'), PhoneNumber::forEvolution($input));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validPhones(): array
    {
        return [
            'local syrian' => ['0944000001', '+963944000001'],
            'e164' => ['+963944000001', '+963944000001'],
            'international prefix' => ['00963944000001', '+963944000001'],
            'spaces and dashes' => ['+963 944-000-001', '+963944000001'],
            'eastern arabic digits' => ['٠٩٤٤٠٠٠٠٠١', '+963944000001'],
            'nine digit syrian' => ['944000001', '+963944000001'],
            'bare international' => ['963944000001', '+963944000001'],
        ];
    }

    #[DataProvider('invalidPhones')]
    public function test_rejects_numbers_outside_e164(string $input): void
    {
        $this->expectException(InvalidPhoneNumber::class);

        PhoneNumber::normalize($input);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidPhones(): array
    {
        return [
            'letters' => ['abc'],
            'short local' => ['12345'],
            'too short' => ['+123'],
        ];
    }
}
