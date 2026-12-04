<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use DateTimeImmutable;

final readonly class CalculationResult
{
    /**
     * @param list<LineResult> $lines
     * @param list<Payment> $payments
     */
    public function __construct(
        public DateTimeImmutable $calculatedAt,
        public array $lines,
        public int $baseSubtotal,
        public int $discountTotal,
        public int $subtotal,
        public Delivery $delivery,
        public ?Gift $gift,
        public int $total,
        public array $payments,
        public ?AppliedPromoCode $promoCode,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currency' => 'RUB',
            'calculated_at' => $this->calculatedAt->format(DATE_ATOM),
            'lines' => array_map(
                static fn (LineResult $line): array => $line->toArray(),
                $this->lines,
            ),
            'summary' => [
                'base_subtotal' => $this->baseSubtotal,
                'discount_total' => $this->discountTotal,
                'subtotal' => $this->subtotal,
                'delivery' => $this->delivery->toArray(),
                'gift' => $this->gift?->toArray(),
                'total' => $this->total,
            ],
            'promo_code' => $this->promoCode?->toArray(),
            'payments' => array_map(
                static fn (Payment $payment): array => $payment->toArray(),
                $this->payments,
            ),
        ];
    }
}
