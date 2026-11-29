<?php

namespace Tests\Unit\Sms;

use App\Sms\LogSmsSender;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class LogSmsSenderTest extends TestCase
{
    public function test_refuses_to_construct_in_production(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The log SMS driver cannot run in production.');

        new LogSmsSender('production');
    }
}
