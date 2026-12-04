<?php

declare(strict_types=1);

namespace App\Infrastructure\Config;

use App\Domain\Catalog\Catalog;
use App\Domain\Catalog\Category;
use App\Domain\Catalog\LegalEntity;
use App\Domain\Catalog\Product;
use App\Domain\Catalog\PromoCode;
use App\Domain\Catalog\Promotion;
use App\Domain\Pricing\DeliveryOption;
use App\Domain\Pricing\DeliveryType;
use App\Domain\Pricing\Rules;
use JsonException;
use LogicException;

final class JsonStoreLoader
{
    public static function load(string $catalogPath, string $rulesPath): Store
    {
        $catalogData = self::readJson($catalogPath, 'catalog');
        $rulesData = self::readJson($rulesPath, 'rules');

        $legalEntities = self::loadLegalEntities(
            self::listField($catalogData, 'legal_entities', 'catalog'),
        );
        $categories = self::loadCategories(
            self::listField($catalogData, 'categories', 'catalog'),
        );
        $products = self::loadProducts(
            self::listField($catalogData, 'products', 'catalog'),
            $categories,
            $legalEntities,
        );
        $promoCodes = self::loadPromoCodes(
            self::listField($catalogData, 'promo_codes', 'catalog'),
        );

        $catalog = new Catalog($products, $categories, $legalEntities, $promoCodes);

        self::assertNoCategoryCycles($catalog);

        return new Store($catalog, self::loadRules($rulesData, $catalog));
    }

    /**
     * @return array<string, mixed>
     */
    private static function readJson(string $path, string $label): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ConfigException(sprintf('Cannot read %s file: %s', $label, $path));
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new ConfigException(sprintf('Cannot read %s file: %s', $label, $path));
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ConfigException(
                sprintf('Invalid JSON in %s: %s', $path, $exception->getMessage()),
                0,
                $exception,
            );
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new ConfigException(sprintf('%s must contain a JSON object.', $path));
        }

        return $data;
    }

    /**
     * @return array<string, LegalEntity>
     */
    private static function loadLegalEntities(array $rows): array
    {
        $entities = [];

        foreach ($rows as $index => $row) {
            $path = sprintf('catalog.legal_entities[%d]', $index);
            self::assertObject($row, $path);

            $id = self::stringField($row, 'id', $path);

            if (isset($entities[$id])) {
                throw new ConfigException(sprintf('Duplicate legal entity id «%s».', $id));
            }

            $entities[$id] = new LegalEntity(
                id: $id,
                name: self::stringField($row, 'name', $path),
            );
        }

        if ($entities === []) {
            throw new ConfigException('At least one legal entity is required.');
        }

        return $entities;
    }

    /**
     * @return array<string, Category>
     */
    private static function loadCategories(array $rows): array
    {
        $categories = [];

        foreach ($rows as $index => $row) {
            $path = sprintf('catalog.categories[%d]', $index);
            self::assertObject($row, $path);

            $id = self::stringField($row, 'id', $path);

            if (isset($categories[$id])) {
                throw new ConfigException(sprintf('Duplicate category id «%s».', $id));
            }

            $parentId = array_key_exists('parent_id', $row) && $row['parent_id'] !== null
                ? self::stringField($row, 'parent_id', $path)
                : null;

            $categories[$id] = new Category(
                id: $id,
                title: self::stringField($row, 'title', $path),
                parentId: $parentId,
                hidden: self::boolField($row, 'hidden', $path, false),
                promotion: self::loadPromotion($row['promotion'] ?? null, $path.'.promotion'),
            );
        }

        foreach ($categories as $category) {
            if ($category->parentId !== null && ! isset($categories[$category->parentId])) {
                throw new ConfigException(sprintf(
                    'Category «%s» references unknown parent «%s».',
                    $category->id,
                    $category->parentId,
                ));
            }
        }

        return $categories;
    }

    /**
     * @param array<string, Category> $categories
     * @param array<string, LegalEntity> $legalEntities
     * @return array<string, Product>
     */
    private static function loadProducts(array $rows, array $categories, array $legalEntities): array
    {
        $products = [];

        foreach ($rows as $index => $row) {
            $path = sprintf('catalog.products[%d]', $index);
            self::assertObject($row, $path);

            $id = self::stringField($row, 'id', $path);

            if (isset($products[$id])) {
                throw new ConfigException(sprintf('Duplicate product id «%s».', $id));
            }

            $categoryIds = $row['category_ids'] ?? [];

            if (! is_array($categoryIds) || ! array_is_list($categoryIds)) {
                throw new ConfigException(sprintf('%s.category_ids must be a list.', $path));
            }

            foreach ($categoryIds as $categoryId) {
                if (! is_string($categoryId) || ! isset($categories[$categoryId])) {
                    throw new ConfigException(sprintf(
                        '%s.category_ids references unknown category «%s».',
                        $path,
                        is_scalar($categoryId) ? (string) $categoryId : get_debug_type($categoryId),
                    ));
                }
            }

            $sellerId = self::stringField($row, 'seller_id', $path);

            if (! isset($legalEntities[$sellerId])) {
                throw new ConfigException(sprintf(
                    'Product «%s» references unknown seller «%s».',
                    $id,
                    $sellerId,
                ));
            }

            $products[$id] = new Product(
                id: $id,
                name: self::stringField($row, 'name', $path),
                price: self::intField($row, 'price', $path, min: 0),
                categoryIds: array_values(array_unique($categoryIds)),
                sellerId: $sellerId,
                sellable: self::boolField($row, 'sellable', $path, true),
            );
        }

        return $products;
    }

    /**
     * @return array<string, PromoCode>
     */
    private static function loadPromoCodes(array $rows): array
    {
        $promoCodes = [];

        foreach ($rows as $index => $row) {
            $path = sprintf('catalog.promo_codes[%d]', $index);
            self::assertObject($row, $path);

            $code = strtoupper(self::stringField($row, 'code', $path));

            if (isset($promoCodes[$code])) {
                throw new ConfigException(sprintf('Duplicate promo code «%s».', $code));
            }

            $validFrom = self::dateField($row, 'valid_from', $path);
            $validTo = self::dateField($row, 'valid_to', $path);
            self::assertDateRange($validFrom, $validTo, $path);

            $minOrderAmount = array_key_exists('min_order_amount', $row) && $row['min_order_amount'] !== null
                ? self::intField($row, 'min_order_amount', $path, min: 0)
                : null;

            $promoCodes[$code] = new PromoCode(
                code: $code,
                title: self::stringField($row, 'title', $path),
                percent: self::intField($row, 'percent', $path, min: 0, max: 100),
                validFrom: $validFrom,
                validTo: $validTo,
                minOrderAmount: $minOrderAmount,
            );
        }

        return $promoCodes;
    }

    private static function loadPromotion(mixed $value, string $path): ?Promotion
    {
        if ($value === null) {
            return null;
        }

        if (! is_array($value) || array_is_list($value)) {
            throw new ConfigException(sprintf('%s must be an object or null.', $path));
        }

        $validFrom = self::dateField($value, 'valid_from', $path);
        $validTo = self::dateField($value, 'valid_to', $path);
        self::assertDateRange($validFrom, $validTo, $path);

        return new Promotion(
            title: self::stringField($value, 'title', $path),
            percent: self::intField($value, 'percent', $path, min: 0, max: 100),
            validFrom: $validFrom,
            validTo: $validTo,
        );
    }

    private static function loadRules(array $data, Catalog $catalog): Rules
    {
        $giftProductId = self::stringField($data, 'gift_product_id', 'rules');

        if (! isset($catalog->products[$giftProductId])) {
            throw new ConfigException(sprintf(
                'Gift product «%s» is missing from the catalog.',
                $giftProductId,
            ));
        }

        $delivery = $data['delivery'] ?? null;

        if (! is_array($delivery) || $delivery === [] || array_is_list($delivery)) {
            throw new ConfigException('rules.delivery must be a non-empty object.');
        }

        $deliveryOptions = [];

        foreach ($delivery as $id => $option) {
            if (! is_string($id) || trim($id) === '') {
                throw new ConfigException('rules.delivery keys must be non-empty strings.');
            }

            $path = 'rules.delivery.'.$id;
            self::assertObject($option, $path);

            $deliveryOptions[$id] = new DeliveryOption(
                id: $id,
                title: self::stringField($option, 'title', $path),
                price: self::intField($option, 'price', $path, min: 0),
            );
        }

        foreach (DeliveryType::cases() as $type) {
            if (! isset($deliveryOptions[$type->value])) {
                throw new ConfigException(sprintf(
                    'rules.delivery must contain a «%s» option.',
                    $type->value,
                ));
            }
        }

        return new Rules(
            registeredDiscountPercent: self::intField(
                $data,
                'registered_discount_percent',
                'rules',
                min: 0,
                max: 100,
            ),
            giftThreshold: self::intField($data, 'gift_threshold', 'rules', min: 0),
            freeDeliveryThreshold: self::intField($data, 'free_delivery_threshold', 'rules', min: 0),
            deliveryOptions: $deliveryOptions,
            giftProductId: $giftProductId,
        );
    }

    private static function assertNoCategoryCycles(Catalog $catalog): void
    {
        foreach (array_keys($catalog->categories) as $categoryId) {
            try {
                $catalog->parentChain($categoryId);
            } catch (LogicException $exception) {
                throw new ConfigException($exception->getMessage(), 0, $exception);
            }
        }
    }

    private static function assertObject(mixed $value, string $path): void
    {
        if (! is_array($value) || array_is_list($value)) {
            throw new ConfigException(sprintf('%s must be an object.', $path));
        }
    }

    /**
     * @return list<mixed>
     */
    private static function listField(array $data, string $key, string $path): array
    {
        if (! array_key_exists($key, $data) || ! is_array($data[$key]) || ! array_is_list($data[$key])) {
            throw new ConfigException(sprintf('%s.%s must be a list.', $path, $key));
        }

        return $data[$key];
    }

    private static function stringField(array $row, string $key, string $path): string
    {
        if (! array_key_exists($key, $row) || ! is_string($row[$key]) || trim($row[$key]) === '') {
            throw new ConfigException(sprintf('%s.%s must be a non-empty string.', $path, $key));
        }

        return trim($row[$key]);
    }

    private static function intField(
        array $row,
        string $key,
        string $path,
        int $min = PHP_INT_MIN,
        int $max = PHP_INT_MAX,
        ?int $default = null,
    ): int {
        if (! array_key_exists($key, $row)) {
            if ($default !== null) {
                return $default;
            }

            throw new ConfigException(sprintf('%s.%s is required.', $path, $key));
        }

        if (! is_int($row[$key])) {
            throw new ConfigException(sprintf('%s.%s must be an integer.', $path, $key));
        }

        if ($row[$key] < $min || $row[$key] > $max) {
            throw new ConfigException(sprintf(
                '%s.%s must be between %d and %d.',
                $path,
                $key,
                $min,
                $max,
            ));
        }

        return $row[$key];
    }

    private static function boolField(array $row, string $key, string $path, bool $default): bool
    {
        if (! array_key_exists($key, $row)) {
            return $default;
        }

        if (! is_bool($row[$key])) {
            throw new ConfigException(sprintf('%s.%s must be a boolean.', $path, $key));
        }

        return $row[$key];
    }

    private static function dateField(array $row, string $key, string $path): string
    {
        $value = self::stringField($row, $key, $path);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new ConfigException(sprintf('%s.%s must use YYYY-MM-DD format.', $path, $key));
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        if (! checkdate($month, $day, $year)) {
            throw new ConfigException(sprintf('%s.%s is not a valid date.', $path, $key));
        }

        return $value;
    }

    private static function assertDateRange(string $from, string $to, string $path): void
    {
        if ($from > $to) {
            throw new ConfigException(sprintf('%s.valid_from must not be after valid_to.', $path));
        }
    }
}
