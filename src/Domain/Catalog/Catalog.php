<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Exception\CartException;
use DateTimeImmutable;
use LogicException;

final readonly class Catalog
{
    /**
     * @param array<string, Product> $products
     * @param array<string, Category> $categories
     * @param array<string, LegalEntity> $legalEntities
     * @param array<string, PromoCode> $promoCodes keyed by upper-case code
     */
    public function __construct(
        public array $products,
        public array $categories,
        public array $legalEntities,
        public array $promoCodes,
    ) {
    }

    public function product(string $id): Product
    {
        return $this->products[$id] ?? throw CartException::productNotFound($id);
    }

    public function category(string $id): Category
    {
        return $this->categories[$id]
            ?? throw new LogicException(sprintf('Category «%s» is missing from the catalog.', $id));
    }

    public function legalEntity(string $id): LegalEntity
    {
        return $this->legalEntities[$id]
            ?? throw new LogicException(sprintf('Legal entity «%s» is missing from the catalog.', $id));
    }

    public function promoCode(string $code): ?PromoCode
    {
        return $this->promoCodes[strtoupper(trim($code))] ?? null;
    }

    /**
     * Returns active promotions of the product's categories and their ancestors.
     *
     * A hidden category is skipped, but its ancestors are still traversed.
     * The result is de-duplicated by category id.
     *
     * @return list<array{category: Category, promotion: Promotion}>
     */
    public function activePromotionsFor(Product $product, DateTimeImmutable $moment): array
    {
        $result = [];
        $seen = [];

        foreach ($product->categoryIds as $categoryId) {
            foreach ($this->parentChain($categoryId) as $category) {
                if (isset($seen[$category->id])) {
                    continue;
                }

                $seen[$category->id] = true;

                if ($category->hidden || $category->promotion === null) {
                    continue;
                }

                if ($category->promotion->isActiveAt($moment)) {
                    $result[] = [
                        'category' => $category,
                        'promotion' => $category->promotion,
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * @return list<Category> the category followed by its ancestors
     */
    public function parentChain(string $categoryId): array
    {
        $chain = [];
        $visited = [];
        $current = $this->category($categoryId);

        while (true) {
            if (isset($visited[$current->id])) {
                throw new LogicException(sprintf('Category cycle detected at «%s».', $current->id));
            }

            $visited[$current->id] = true;
            $chain[] = $current;

            if ($current->parentId === null) {
                break;
            }

            $current = $this->category($current->parentId);
        }

        return $chain;
    }

    /**
     * @return list<Product>
     */
    public function sellableProducts(): array
    {
        return array_values(array_filter(
            $this->products,
            static fn (Product $product): bool => $product->sellable,
        ));
    }
}
