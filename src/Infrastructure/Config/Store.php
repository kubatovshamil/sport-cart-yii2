<?php

declare(strict_types=1);

namespace App\Infrastructure\Config;

use App\Domain\Catalog\Catalog;
use App\Domain\Pricing\Rules;

final readonly class Store
{
    public function __construct(
        public Catalog $catalog,
        public Rules $rules,
    ) {
    }
}
