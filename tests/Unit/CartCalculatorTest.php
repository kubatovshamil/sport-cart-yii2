<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Cart\CartCommand;
use App\Domain\Cart\CartItem;
use App\Domain\Exception\CartException;
use App\Domain\Pricing\CartCalculator;
use App\Domain\Pricing\DeliveryType;
use App\Domain\Pricing\PaymentSplitter;
use App\Domain\Pricing\Rules;
use App\Infrastructure\Config\Store;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestStore;

final class CartCalculatorTest extends TestCase
{
    private Store $store;
    private CartCalculator $calculator;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->store = TestStore::load();
        $this->calculator = new CartCalculator(
            $this->store->catalog,
            $this->store->rules,
            new PaymentSplitter(),
        );
        $this->now = new DateTimeImmutable('2026-12-15 12:00:00', new DateTimeZone('Europe/Moscow'));
    }

    public function test_registered_category_and_promo_discounts_are_additive(): void
    {
        $result = $this->calculator->calculate(
            $this->command([['whey-90', 2]], registered: true, promoCode: 'SPORT10'),
        );

        $line = $result->lines[0];

        self::assertSame(7000, $line->baseAmount);
        self::assertSame(25, $line->discountPercent);
        self::assertSame(1750, $line->discountAmount);
        self::assertSame(5250, $line->total);
        self::assertSame(5250, $result->subtotal);
        self::assertSame(700, $result->promoCode?->discountAmount);
        self::assertTrue($result->delivery->free);
        self::assertSame(0, $result->delivery->cost());
        self::assertSame('gift-bar', $result->gift?->productId);
        self::assertSame(5250, $result->total);
    }

    public function test_category_discounts_do_not_stack_and_hidden_promotion_is_ignored(): void
    {
        $result = $this->calculator->calculate($this->command([['whey-iso', 2]]));

        $line = $result->lines[0];

        self::assertSame(8400, $line->baseAmount);
        self::assertSame(15, $line->discountPercent);
        self::assertSame(1260, $line->discountAmount);
        self::assertSame(7140, $line->total);
        self::assertCount(1, $line->discounts);
        self::assertSame('protein-sale', $line->discounts[0]->id);
    }

    public function test_hidden_category_promotion_is_not_applied(): void
    {
        $result = $this->calculator->calculate($this->command([['shaker-700', 1]]));

        $line = $result->lines[0];

        self::assertSame(0, $line->discountPercent);
        self::assertSame(900, $line->total);
        self::assertFalse($result->delivery->free);
        self::assertSame(350, $result->delivery->cost());
        self::assertNull($result->gift);
        self::assertSame(1250, $result->total);
    }

    public function test_nested_category_promotion_is_inherited(): void
    {
        $result = $this->calculator->calculate($this->command([['whey-90', 1]]));

        self::assertSame(10, $result->lines[0]->discountPercent);
        self::assertSame(3150, $result->lines[0]->total);
        self::assertSame('sports-nutrition', $result->lines[0]->discounts[0]->id);
    }

    public function test_promo_min_order_is_checked_after_other_discounts(): void
    {
        $exception = $this->assertCartError(
            'PROMO_CODE_MIN_ORDER_NOT_REACHED',
            fn () => $this->calculator->calculate(
                $this->command([['whey-90', 1]], registered: true, promoCode: 'SPORT10'),
            ),
        );

        self::assertSame(3000, $exception->details()['required']);
        self::assertSame(2975, $exception->details()['actual']);
    }

    public function test_expired_promo_code_is_rejected(): void
    {
        $exception = $this->assertCartError(
            'PROMO_CODE_NOT_ACTIVE',
            fn () => $this->calculator->calculate(
                $this->command([['whey-90', 1]], promoCode: 'EXPIRED20'),
            ),
        );

        self::assertSame('expired', $exception->details()['state']);
    }

    public function test_promo_code_is_rejected_before_start(): void
    {
        $beforeStart = new DateTimeImmutable('2026-11-30 12:00:00', new DateTimeZone('Europe/Moscow'));

        $exception = $this->assertCartError(
            'PROMO_CODE_NOT_ACTIVE',
            fn () => $this->calculator->calculate(
                $this->command([['whey-90', 2]], promoCode: 'NEWYEAR15', now: $beforeStart),
            ),
        );

        self::assertSame('not_started', $exception->details()['state']);
    }

    public function test_promo_code_lookup_is_case_insensitive(): void
    {
        $result = $this->calculator->calculate(
            $this->command([['whey-90', 2]], promoCode: 'sport10'),
        );

        self::assertSame('SPORT10', $result->promoCode?->code);
    }

    public function test_express_delivery_is_never_free(): void
    {
        $result = $this->calculator->calculate(
            $this->command(
                [['whey-90', 2]],
                registered: true,
                promoCode: 'SPORT10',
                delivery: DeliveryType::Express,
            ),
        );

        self::assertFalse($result->delivery->free);
        self::assertSame(700, $result->delivery->cost());
        self::assertSame('express_always_paid', $result->delivery->reason);
        self::assertSame(5950, $result->total);
    }

    public function test_gift_and_free_delivery_use_the_discounted_subtotal_boundary(): void
    {
        $atThreshold = $this->calculatorWithRules(new Rules(
            registeredDiscountPercent: $this->store->rules->registeredDiscountPercent,
            giftThreshold: 5250,
            freeDeliveryThreshold: 5250,
            deliveryOptions: $this->store->rules->deliveryOptions,
            giftProductId: $this->store->rules->giftProductId,
        ))->calculate(
            $this->command([['whey-90', 2]], registered: true, promoCode: 'SPORT10'),
        );

        self::assertTrue($atThreshold->delivery->free);
        self::assertSame(0, $atThreshold->delivery->cost());
        self::assertSame('gift-bar', $atThreshold->gift?->productId);

        $belowThreshold = $this->calculatorWithRules(new Rules(
            registeredDiscountPercent: $this->store->rules->registeredDiscountPercent,
            giftThreshold: 5251,
            freeDeliveryThreshold: 5251,
            deliveryOptions: $this->store->rules->deliveryOptions,
            giftProductId: $this->store->rules->giftProductId,
        ))->calculate(
            $this->command([['whey-90', 2]], registered: true, promoCode: 'SPORT10'),
        );

        self::assertFalse($belowThreshold->delivery->free);
        self::assertSame(350, $belowThreshold->delivery->cost());
        self::assertNull($belowThreshold->gift);
        self::assertSame(5600, $belowThreshold->total);
    }

    public function test_payment_split_allocates_delivery_proportionally(): void
    {
        $result = $this->calculator->calculate(
            $this->command(
                [['whey-90', 2], ['tshirt-sport', 1]],
                registered: true,
                promoCode: 'SPORT10',
                delivery: DeliveryType::Express,
            ),
        );

        self::assertSame(7375, $result->subtotal);
        self::assertSame(700, $result->delivery->cost());
        self::assertSame(8075, $result->total);
        self::assertCount(2, $result->payments);

        self::assertSame('le-1', $result->payments[0]->legalEntityId);
        self::assertSame(5250, $result->payments[0]->goodsTotal);
        self::assertSame(498, $result->payments[0]->delivery);
        self::assertSame(5748, $result->payments[0]->amount);

        self::assertSame('le-2', $result->payments[1]->legalEntityId);
        self::assertSame(2125, $result->payments[1]->goodsTotal);
        self::assertSame(202, $result->payments[1]->delivery);
        self::assertSame(2327, $result->payments[1]->amount);

        self::assertSame(
            $result->total,
            array_sum(array_map(static fn ($payment): int => $payment->amount, $result->payments)),
        );
    }

    public function test_duplicate_cart_lines_are_aggregated(): void
    {
        $result = $this->calculator->calculate(
            $this->command([['whey-90', 1], ['whey-90', 1]], registered: true, promoCode: 'SPORT10'),
        );

        self::assertCount(1, $result->lines);
        self::assertSame(2, $result->lines[0]->quantity);
        self::assertSame(5250, $result->lines[0]->total);
    }

    public function test_category_dates_are_evaluated_in_moscow_time(): void
    {
        $lastMinute = new DateTimeImmutable('2027-01-15 23:59:59', new DateTimeZone('Europe/Moscow'));
        $nextDay = new DateTimeImmutable('2027-01-16 00:00:00', new DateTimeZone('Europe/Moscow'));

        $before = $this->calculator->calculate(
            $this->command([['whey-iso', 1]], now: $lastMinute),
        );
        $after = $this->calculator->calculate(
            $this->command([['whey-iso', 1]], now: $nextDay),
        );

        self::assertSame(15, $before->lines[0]->discountPercent);
        self::assertSame(10, $after->lines[0]->discountPercent);

        $utcSameMoment = new DateTimeImmutable('2027-01-15 21:30:00', new DateTimeZone('UTC'));
        $fromUtc = $this->calculator->calculate(
            $this->command([['whey-iso', 1]], now: $utcSameMoment),
        );

        self::assertSame(10, $fromUtc->lines[0]->discountPercent);
        self::assertSame('2027-01-16T00:30:00+03:00', $fromUtc->calculatedAt->format(DATE_ATOM));
    }

    public function test_unknown_product_is_rejected(): void
    {
        $this->assertCartError(
            'PRODUCT_NOT_FOUND',
            fn () => $this->calculator->calculate($this->command([['missing', 1]])),
        );
    }

    public function test_gift_product_cannot_be_added_to_cart(): void
    {
        $this->assertCartError(
            'PRODUCT_NOT_SELLABLE',
            fn () => $this->calculator->calculate($this->command([['gift-bar', 1]])),
        );
    }

    public function test_empty_cart_is_rejected(): void
    {
        $this->assertCartError(
            'CART_EMPTY',
            fn () => $this->calculator->calculate($this->command([])),
        );
    }

    private function calculatorWithRules(Rules $rules): CartCalculator
    {
        return new CartCalculator(
            $this->store->catalog,
            $rules,
            new PaymentSplitter(),
        );
    }

    /**
     * @param list<array{0: string, 1: int}> $items
     */
    private function command(
        array $items,
        bool $registered = false,
        ?string $promoCode = null,
        DeliveryType $delivery = DeliveryType::Standard,
        ?DateTimeImmutable $now = null,
    ): CartCommand {
        return new CartCommand(
            items: array_map(
                static fn (array $item): CartItem => new CartItem($item[0], $item[1]),
                $items,
            ),
            registered: $registered,
            promoCode: $promoCode,
            deliveryType: $delivery,
            now: $now ?? $this->now,
        );
    }

    private function assertCartError(string $code, callable $callback): CartException
    {
        try {
            $callback();
        } catch (CartException $exception) {
            self::assertSame($code, $exception->errorCode());

            return $exception;
        }

        self::fail(sprintf('Expected CartException with code «%s».', $code));
    }
}
