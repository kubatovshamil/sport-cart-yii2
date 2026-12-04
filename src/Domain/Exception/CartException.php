<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;

final class CartException extends RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    private function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->details;
    }

    public static function emptyCart(): self
    {
        return new self('CART_EMPTY', 'Корзина пуста.');
    }

    public static function productNotFound(string $productId): self
    {
        return new self(
            'PRODUCT_NOT_FOUND',
            sprintf('Товар «%s» не найден в каталоге.', $productId),
            ['product_id' => $productId],
        );
    }

    public static function productNotSellable(string $productId): self
    {
        return new self(
            'PRODUCT_NOT_SELLABLE',
            sprintf('Товар «%s» нельзя добавить в корзину.', $productId),
            ['product_id' => $productId],
        );
    }

    public static function promoCodeNotFound(string $code): self
    {
        return new self(
            'PROMO_CODE_NOT_FOUND',
            sprintf('Промокод «%s» не найден.', $code),
            ['promo_code' => $code],
        );
    }

    public static function promoCodeNotActive(
        string $code,
        string $state,
        string $validFrom,
        string $validTo,
    ): self {
        $message = match ($state) {
            'expired' => sprintf('Срок действия промокода «%s» истёк.', $code),
            default => sprintf('Промокод «%s» ещё не начал действовать.', $code),
        };

        return new self(
            'PROMO_CODE_NOT_ACTIVE',
            $message,
            [
                'promo_code' => $code,
                'state' => $state,
                'valid_from' => $validFrom,
                'valid_to' => $validTo,
            ],
        );
    }

    public static function promoCodeMinOrder(string $code, int $required, int $actual): self
    {
        return new self(
            'PROMO_CODE_MIN_ORDER_NOT_REACHED',
            sprintf(
                'Для промокода «%s» нужна сумма заказа не меньше %d ₽, сейчас %d ₽.',
                $code,
                $required,
                $actual,
            ),
            [
                'promo_code' => $code,
                'required' => $required,
                'actual' => $actual,
            ],
        );
    }

    /**
     * @param array<string, mixed> $details
     */
    public static function invalidRequest(string $message, array $details = []): self
    {
        return new self('VALIDATION_ERROR', $message, $details);
    }
}
