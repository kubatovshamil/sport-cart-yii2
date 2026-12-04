<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use LogicException;

final readonly class Rules
{
    /**
     * @param array<string, DeliveryOption> $deliveryOptions
     */
    public function __construct(
        public int $registeredDiscountPercent,
        public int $giftThreshold,
        public int $freeDeliveryThreshold,
        public array $deliveryOptions,
        public string $giftProductId,
    ) {
    }

    public function deliveryOption(DeliveryType $type): DeliveryOption
    {
        return $this->deliveryOptions[$type->value]
            ?? throw new LogicException(sprintf('Delivery option «%s» is not configured.', $type->value));
    }
}
