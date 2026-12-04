<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final readonly class Payment
{
    public function __construct(
        public string $legalEntityId,
        public string $legalEntityName,
        public int $goodsTotal,
        public int $delivery,
        public int $amount,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'legal_entity' => [
                'id' => $this->legalEntityId,
                'name' => $this->legalEntityName,
            ],
            'goods_total' => $this->goodsTotal,
            'delivery' => $this->delivery,
            'amount' => $this->amount,
        ];
    }
}
