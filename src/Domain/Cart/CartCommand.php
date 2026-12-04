<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use App\Domain\Pricing\DeliveryType;
use DateTimeImmutable;

final readonly class CartCommand
{
    /**
     * @param list<CartItem> $items
     */
    public function __construct(
        public array $items,
        public bool $registered,
        public ?string $promoCode,
        public DeliveryType $deliveryType,
        public DateTimeImmutable $now,
    ) {
    }
}
