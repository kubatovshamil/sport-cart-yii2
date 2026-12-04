<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Support\Percent;
use PHPUnit\Framework\TestCase;

final class PercentTest extends TestCase
{
    public function test_it_rounds_half_up(): void
    {
        self::assertSame(33, Percent::of(333, 10));
        self::assertSame(34, Percent::of(335, 10));
        self::assertSame(0, Percent::of(10, 0));
        self::assertSame(10, Percent::of(10, 100));
        self::assertSame(10, Percent::of(10, 150));
    }
}
