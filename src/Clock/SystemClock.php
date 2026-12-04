<?php

declare(strict_types=1);

namespace App\Clock;

use DateTimeImmutable;
use DateTimeZone;

final readonly class SystemClock implements Clock
{
    public function __construct(
        private DateTimeZone $timeZone = new DateTimeZone('Europe/Moscow'),
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', $this->timeZone);
    }
}
