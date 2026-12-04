<?php

declare(strict_types=1);

namespace App\Domain\Cart;

final readonly class CartItem
{
    public function __construct(
        public string $productId,
        public int $quantity,
    ) {
    }
}
