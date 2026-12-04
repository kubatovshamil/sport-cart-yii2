<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final readonly class AppliedDiscount
{
    public function __construct(
        public DiscountSource $source,
        public string $id,
        public string $title,
        public int $percent,
    ) {
    }

    /**
     * @return array{source: string, id: string, title: string, percent: int}
     */
    public function toArray(): array
    {
        return [
            'source' => $this->source->value,
            'id' => $this->id,
            'title' => $this->title,
            'percent' => $this->percent,
        ];
    }
}
