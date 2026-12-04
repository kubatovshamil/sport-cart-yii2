<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final readonly class DeliveryOption
{
    public function __construct(
        public string $id,
        public string $title,
        public int $price,
    ) {
    }
}
