<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

final readonly class LegalEntity
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
