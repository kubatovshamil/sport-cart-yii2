<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Catalog\Catalog;
use App\Domain\Catalog\PromoCode;
use App\Domain\Pricing\DeliveryOption;
use App\Domain\Pricing\Rules;
use DateTimeImmutable;
use DateTimeZone;

final class CatalogPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Catalog $catalog, Rules $rules, DateTimeImmutable $now): array
    {
        $now = $now->setTimezone(new DateTimeZone('Europe/Moscow'));

        $categories = [];

        foreach ($catalog->categories as $category) {
            $promotion = $category->promotion;

            $categories[] = [
                'id' => $category->id,
                'title' => $category->title,
                'parent_id' => $category->parentId,
                'hidden' => $category->hidden,
                'promotion' => $promotion === null
                    ? null
                    : $promotion->toArray() + ['active_now' => $promotion->isActiveAt($now)],
            ];
        }

        $products = [];

        foreach ($catalog->sellableProducts() as $product) {
            $seller = $catalog->legalEntity($product->sellerId);

            $products[] = [
                'id' => $product->id,
                'name' => $product->name,
                'price' => $product->price,
                'category_ids' => $product->categoryIds,
                'seller' => [
                    'id' => $seller->id,
                    'name' => $seller->name,
                ],
            ];
        }

        $promoCodes = [];

        foreach ($catalog->promoCodes as $promoCode) {
            $promoCodes[] = $this->promoCode($promoCode, $now);
        }

        $delivery = [];

        foreach ($rules->deliveryOptions as $id => $option) {
            $delivery[$id] = $this->deliveryOption($option);
        }

        $legalEntities = [];

        foreach ($catalog->legalEntities as $entity) {
            $legalEntities[] = [
                'id' => $entity->id,
                'name' => $entity->name,
            ];
        }

        return [
            'server_time' => $now->format(DATE_ATOM),
            'categories' => $categories,
            'products' => $products,
            'promo_codes' => $promoCodes,
            'legal_entities' => $legalEntities,
            'rules' => [
                'registered_discount_percent' => $rules->registeredDiscountPercent,
                'gift_threshold' => $rules->giftThreshold,
                'free_delivery_threshold' => $rules->freeDeliveryThreshold,
                'gift_product_id' => $rules->giftProductId,
                'delivery' => $delivery,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function promoCode(PromoCode $promoCode, DateTimeImmutable $now): array
    {
        return [
            'code' => $promoCode->code,
            'title' => $promoCode->title,
            'percent' => $promoCode->percent,
            'valid_from' => $promoCode->validFrom,
            'valid_to' => $promoCode->validTo,
            'min_order_amount' => $promoCode->minOrderAmount,
            'active_now' => $promoCode->isActiveAt($now),
        ];
    }

    /**
     * @return array{title: string, price: int}
     */
    private function deliveryOption(DeliveryOption $option): array
    {
        return [
            'title' => $option->title,
            'price' => $option->price,
        ];
    }
}
