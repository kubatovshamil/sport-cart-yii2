<?php

declare(strict_types=1);

namespace app\models;

use App\Domain\Cart\CartCommand;
use App\Domain\Cart\CartItem;
use App\Domain\Pricing\DeliveryType;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use yii\base\Model;

final class CalculateCartForm extends Model
{
    public const MAX_ITEMS = 50;
    public const MAX_QUANTITY = 99;

    /** @var mixed */
    public $items;

    /** @var mixed */
    public $registered = false;

    /** @var mixed */
    public $promoCode;

    /** @var mixed */
    public $delivery = 'standard';

    /** @var mixed */
    public $now;

    public function rules(): array
    {
        return [
            [['items'], 'required', 'message' => 'Поле «Товары» обязательно.'],
            [['items'], 'validateItems'],
            [['registered'], 'boolean', 'message' => 'Поле customer.registered должно быть boolean.'],
            [['promoCode'], 'string', 'max' => 64, 'message' => 'Поле promo_code слишком длинное.'],
            [
                ['delivery'],
                'in',
                'range' => array_map(
                    static fn (DeliveryType $type): string => $type->value,
                    DeliveryType::cases(),
                ),
                'message' => 'Неизвестный способ доставки.',
                'skipOnEmpty' => false,
            ],
            [['now'], 'validateNow', 'skipOnEmpty' => false],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'items' => 'Товары',
            'registered' => 'Зарегистрированный покупатель',
            'promoCode' => 'Промокод',
            'delivery' => 'Доставка',
            'now' => 'Дата расчёта',
        ];
    }

    public function validateItems(string $attribute): void
    {
        if (! is_array($this->items) || ! array_is_list($this->items) || $this->items === []) {
            $this->addError($attribute, 'Поле items должно быть непустым массивом.');
            return;
        }

        if (count($this->items) > self::MAX_ITEMS) {
            $this->addError($attribute, sprintf(
                'В корзине не может быть больше %d строк.',
                self::MAX_ITEMS,
            ));
            return;
        }

        foreach ($this->items as $index => $row) {
            $field = sprintf('items[%d]', $index);

            if (! is_array($row) || array_is_list($row)) {
                $this->addError($attribute, sprintf('%s: каждая строка должна быть объектом.', $field));
                continue;
            }

            $productId = $row['product_id'] ?? null;

            if (! is_string($productId) || trim($productId) === '') {
                $this->addError($attribute, sprintf('%s.product_id: укажите непустую строку.', $field));
                continue;
            }

            if (strlen(trim($productId)) > 64) {
                $this->addError($attribute, sprintf('%s.product_id: значение слишком длинное.', $field));
                continue;
            }

            $quantity = $row['quantity'] ?? null;

            if (! is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
                $this->addError($attribute, sprintf(
                    '%s.quantity: количество должно быть целым числом от 1 до %d.',
                    $field,
                    self::MAX_QUANTITY,
                ));
            }
        }
    }

    public function validateNow(string $attribute): void
    {
        if ($this->now === null || $this->now === '') {
            return;
        }

        if (! is_string($this->now) || trim($this->now) === '') {
            $this->addError($attribute, 'Поле now должно быть датой в формате ISO 8601.');
            return;
        }

        if ($this->parseNowValue(trim($this->now)) === null) {
            $this->addError($attribute, 'Поле now должно быть датой в формате ISO 8601.');
        }
    }

    public function toCommand(?DateTimeImmutable $current = null): CartCommand
    {
        $items = [];

        foreach ((array) $this->items as $row) {
            $items[] = new CartItem(
                productId: trim((string) $row['product_id']),
                quantity: (int) $row['quantity'],
            );
        }

        $promoCode = $this->promoCode === null ? null : trim((string) $this->promoCode);
        $promoCode = $promoCode === null || $promoCode === '' ? null : strtoupper($promoCode);

        $now = $this->now === null || $this->now === ''
            ? null
            : $this->parseNowValue(trim((string) $this->now));

        return new CartCommand(
            items: $items,
            registered: (bool) $this->registered,
            promoCode: $promoCode,
            deliveryType: DeliveryType::from((string) $this->delivery),
            now: $now ?? $current ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow')),
        );
    }

    private function parseNowValue(string $value): ?DateTimeImmutable
    {
        $timeZone = new DateTimeZone('Europe/Moscow');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            if (! $this->isValidDatePart($value)) {
                return null;
            }

            return new DateTimeImmutable($value.' 00:00:00', $timeZone);
        }

        if (preg_match(
            '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})?$/',
            $value,
        ) !== 1) {
            return null;
        }

        if (! $this->isValidDatePart(substr($value, 0, 10))) {
            return null;
        }

        $hasTimeZone = preg_match('/(?:Z|[+-]\d{2}:\d{2})$/', $value) === 1;

        try {
            return $hasTimeZone
                ? new DateTimeImmutable($value)
                : new DateTimeImmutable($value, $timeZone);
        } catch (Exception) {
            return null;
        }
    }

    private function isValidDatePart(string $date): bool
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year);
    }
}
