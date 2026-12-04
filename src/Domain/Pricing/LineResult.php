<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final readonly class LineResult
{
    /**
     * @param list<AppliedDiscount> $discounts
     */
    public function __construct(
        public string $productId,
        public string $name,
        public int $quantity,
        public int $unitPrice,
        public int $baseAmount,
        public array $discounts,
        public int $discountPercent,
        public int $discountAmount,
        public int $total,
        public string $sellerId,
        public string $sellerName,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'name' => $this->name,
            'quantity' => $this->quantity,
            'unit_price' => $this->unitPrice,
            'base_amount' => $this->baseAmount,
            'discounts' => array_map(
                static fn (AppliedDiscount $discount): array => $discount->toArray(),
                $this->discounts,
            ),
            'discount_percent' => $this->discountPercent,
            'discount_amount' => $this->discountAmount,
            'total' => $this->total,
            'seller' => [
                'id' => $this->sellerId,
                'name' => $this->sellerName,
            ],
        ];
    }
}
