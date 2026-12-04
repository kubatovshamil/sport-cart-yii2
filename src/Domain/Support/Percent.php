<?php

declare(strict_types=1);

namespace App\Domain\Support;

final class Percent
{
    /**
     * Returns a whole-ruble percentage of an amount, rounded half up.
     *
     * Integer arithmetic is used on purpose: money never goes through floats.
     */
    public static function of(int $amount, int $percent): int
    {
        if ($amount <= 0 || $percent <= 0) {
            return 0;
        }

        if ($percent >= 100) {
            return $amount;
        }

        return intdiv($amount * $percent + 50, 100);
    }
}
