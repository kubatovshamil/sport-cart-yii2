<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Cart\CartCommand;
use App\Domain\Cart\CartItem;
use App\Domain\Catalog\Catalog;
use App\Domain\Catalog\Product;
use App\Domain\Catalog\PromoCode;
use App\Domain\Catalog\PromoCodeState;
use App\Domain\Exception\CartException;
use App\Domain\Support\Percent;
use DateTimeImmutable;
use DateTimeZone;

final readonly class CartCalculator
{
    public function __construct(
        private Catalog $catalog,
        private Rules $rules,
        private PaymentSplitter $paymentSplitter,
    ) {
    }

    public function calculate(CartCommand $command): CalculationResult
    {
        $items = $this->normalizeItems($command->items);
        $promoCode = $this->resolvePromoCode($command->promoCode, $command->now);

        /** @var list<array{product: Product, quantity: int}> $resolvedItems */
        $resolvedItems = [];

        foreach ($items as $item) {
            $product = $this->catalog->product($item->productId);

            if (! $product->sellable) {
                throw CartException::productNotSellable($product->id);
            }

            $resolvedItems[] = [
                'product' => $product,
                'quantity' => $item->quantity,
            ];
        }

        $subtotalWithoutPromo = 0;

        foreach ($resolvedItems as $resolved) {
            $line = $this->priceLine(
                $resolved['product'],
                $resolved['quantity'],
                $command->registered,
                null,
                $command->now,
            );
            $subtotalWithoutPromo += $line->total;
        }

        if (
            $promoCode !== null
            && $promoCode->minOrderAmount !== null
            && $subtotalWithoutPromo < $promoCode->minOrderAmount
        ) {
            throw CartException::promoCodeMinOrder(
                $promoCode->code,
                $promoCode->minOrderAmount,
                $subtotalWithoutPromo,
            );
        }

        $lines = [];
        $baseSubtotal = 0;
        $subtotal = 0;

        foreach ($resolvedItems as $resolved) {
            $line = $this->priceLine(
                $resolved['product'],
                $resolved['quantity'],
                $command->registered,
                $promoCode,
                $command->now,
            );

            $lines[] = $line;
            $baseSubtotal += $line->baseAmount;
            $subtotal += $line->total;
        }

        $delivery = $this->resolveDelivery($command->deliveryType, $subtotal);
        $gift = $this->resolveGift($subtotal);
        $total = $subtotal + $delivery->cost();

        $appliedPromo = $promoCode !== null
            ? new AppliedPromoCode(
                code: $promoCode->code,
                title: $promoCode->title,
                percent: $promoCode->percent,
                discountAmount: $subtotalWithoutPromo - $subtotal,
            )
            : null;

        return new CalculationResult(
            calculatedAt: $command->now->setTimezone(new DateTimeZone('Europe/Moscow')),
            lines: $lines,
            baseSubtotal: $baseSubtotal,
            discountTotal: $baseSubtotal - $subtotal,
            subtotal: $subtotal,
            delivery: $delivery,
            gift: $gift,
            total: $total,
            payments: $this->paymentSplitter->split(
                $lines,
                $delivery->cost(),
                $this->catalog->legalEntities,
            ),
            promoCode: $appliedPromo,
        );
    }

    private function priceLine(
        Product $product,
        int $quantity,
        bool $registered,
        ?PromoCode $promoCode,
        DateTimeImmutable $now,
    ): LineResult {
        $baseAmount = $product->price * $quantity;
        $discounts = [];
        $totalPercent = 0;

        $categoryPromotions = $this->catalog->activePromotionsFor($product, $now);

        usort($categoryPromotions, static function (array $a, array $b): int {
            return ($b['promotion']->percent <=> $a['promotion']->percent)
                ?: strcmp($a['category']->id, $b['category']->id);
        });

        if ($categoryPromotions !== []) {
            $best = $categoryPromotions[0];

            $discounts[] = new AppliedDiscount(
                source: DiscountSource::Category,
                id: $best['category']->id,
                title: $best['promotion']->title,
                percent: $best['promotion']->percent,
            );
            $totalPercent += $best['promotion']->percent;
        }

        if ($registered && $this->rules->registeredDiscountPercent > 0) {
            $discounts[] = new AppliedDiscount(
                source: DiscountSource::Registered,
                id: 'registered',
                title: 'Скидка зарегистрированного покупателя',
                percent: $this->rules->registeredDiscountPercent,
            );
            $totalPercent += $this->rules->registeredDiscountPercent;
        }

        if ($promoCode !== null) {
            $discounts[] = new AppliedDiscount(
                source: DiscountSource::PromoCode,
                id: $promoCode->code,
                title: sprintf('Промокод %s', $promoCode->code),
                percent: $promoCode->percent,
            );
            $totalPercent += $promoCode->percent;
        }

        $totalPercent = min(100, $totalPercent);
        $discountAmount = Percent::of($baseAmount, $totalPercent);
        $seller = $this->catalog->legalEntity($product->sellerId);

        return new LineResult(
            productId: $product->id,
            name: $product->name,
            quantity: $quantity,
            unitPrice: $product->price,
            baseAmount: $baseAmount,
            discounts: $discounts,
            discountPercent: $totalPercent,
            discountAmount: $discountAmount,
            total: $baseAmount - $discountAmount,
            sellerId: $seller->id,
            sellerName: $seller->name,
        );
    }

    private function resolvePromoCode(?string $promoCode, DateTimeImmutable $now): ?PromoCode
    {
        if ($promoCode === null) {
            return null;
        }

        $resolved = $this->catalog->promoCode($promoCode);

        if ($resolved === null) {
            throw CartException::promoCodeNotFound($promoCode);
        }

        $state = $resolved->stateAt($now);

        if ($state !== PromoCodeState::Active) {
            throw CartException::promoCodeNotActive(
                $resolved->code,
                $state->value,
                $resolved->validFrom,
                $resolved->validTo,
            );
        }

        return $resolved;
    }

    private function resolveDelivery(DeliveryType $type, int $subtotal): Delivery
    {
        $option = $this->rules->deliveryOption($type);

        if ($type === DeliveryType::Express) {
            return new Delivery(
                type: $type,
                title: $option->title,
                price: $option->price,
                free: false,
                reason: 'express_always_paid',
            );
        }

        if ($subtotal >= $this->rules->freeDeliveryThreshold) {
            return new Delivery(
                type: $type,
                title: $option->title,
                price: $option->price,
                free: true,
                reason: 'free_threshold_reached',
            );
        }

        return new Delivery(
            type: $type,
            title: $option->title,
            price: $option->price,
            free: false,
            reason: 'below_free_threshold',
        );
    }

    private function resolveGift(int $subtotal): ?Gift
    {
        if ($subtotal < $this->rules->giftThreshold) {
            return null;
        }

        $product = $this->catalog->product($this->rules->giftProductId);

        return new Gift(
            productId: $product->id,
            name: $product->name,
            quantity: 1,
            price: 0,
        );
    }

    /**
     * @param list<CartItem> $items
     * @return list<CartItem>
     */
    private function normalizeItems(array $items): array
    {
        $aggregated = [];

        foreach ($items as $item) {
            if ($item->quantity < 1) {
                throw CartException::invalidRequest(
                    'Количество товара должно быть положительным.',
                    ['product_id' => $item->productId],
                );
            }

            $aggregated[$item->productId] = ($aggregated[$item->productId] ?? 0) + $item->quantity;
        }

        if ($aggregated === []) {
            throw CartException::emptyCart();
        }

        $normalized = [];

        foreach ($aggregated as $productId => $quantity) {
            $normalized[] = new CartItem($productId, $quantity);
        }

        return $normalized;
    }
}
