<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

final readonly class Category
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $parentId,
        public bool $hidden,
        public ?Promotion $promotion,
    ) {
    }
}
