<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final readonly class Delivery
{
    public function __construct(
        public DeliveryType $type,
        public string $title,
        public int $price,
        public bool $free,
        public string $reason,
    ) {
    }

    public function cost(): int
    {
        return $this->free ? 0 : $this->price;
    }

    /**
     * @return array{type: string, title: string, price: int, cost: int, free: bool, reason: string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'title' => $this->title,
            'price' => $this->price,
            'cost' => $this->cost(),
            'free' => $this->free,
            'reason' => $this->reason,
        ];
    }
}
