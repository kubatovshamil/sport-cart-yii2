<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final readonly class Gift
{
    public function __construct(
        public string $productId,
        public string $name,
        public int $quantity,
        public int $price,
    ) {
    }

    /**
     * @return array{product_id: string, name: string, quantity: int, price: int}
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'name' => $this->name,
            'quantity' => $this->quantity,
            'price' => $this->price,
        ];
    }
}
