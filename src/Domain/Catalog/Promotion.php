<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use DateTimeImmutable;
use DateTimeZone;

final readonly class Promotion
{
    public function __construct(
        public string $title,
        public int $percent,
        public string $validFrom,
        public string $validTo,
    ) {
    }

    public function isActiveAt(DateTimeImmutable $moment): bool
    {
        $dateInMoscow = $moment
            ->setTimezone(new DateTimeZone('Europe/Moscow'))
            ->format('Y-m-d');

        return $dateInMoscow >= $this->validFrom && $dateInMoscow <= $this->validTo;
    }

    /**
     * @return array{title: string, percent: int, valid_from: string, valid_to: string}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'percent' => $this->percent,
            'valid_from' => $this->validFrom,
            'valid_to' => $this->validTo,
        ];
    }
}
