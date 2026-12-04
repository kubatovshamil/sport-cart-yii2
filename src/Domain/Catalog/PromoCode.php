<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use DateTimeImmutable;
use DateTimeZone;

final readonly class PromoCode
{
    public function __construct(
        public string $code,
        public string $title,
        public int $percent,
        public string $validFrom,
        public string $validTo,
        public ?int $minOrderAmount,
    ) {
    }

    public function stateAt(DateTimeImmutable $moment): PromoCodeState
    {
        $dateInMoscow = $moment
            ->setTimezone(new DateTimeZone('Europe/Moscow'))
            ->format('Y-m-d');

        if ($dateInMoscow < $this->validFrom) {
            return PromoCodeState::NotStarted;
        }

        if ($dateInMoscow > $this->validTo) {
            return PromoCodeState::Expired;
        }

        return PromoCodeState::Active;
    }

    public function isActiveAt(DateTimeImmutable $moment): bool
    {
        return $this->stateAt($moment) === PromoCodeState::Active;
    }
}
