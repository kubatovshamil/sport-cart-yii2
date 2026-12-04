<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final readonly class AppliedPromoCode
{
    public function __construct(
        public string $code,
        public string $title,
        public int $percent,
        public int $discountAmount,
    ) {
    }

    /**
     * @return array{code: string, title: string, percent: int, discount_amount: int}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'percent' => $this->percent,
            'discount_amount' => $this->discountAmount,
        ];
    }
}
