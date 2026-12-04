<?php

declare(strict_types=1);

namespace App\Http;

use App\Clock\Clock;
use App\Domain\Cart\CartCommand;
use App\Domain\Cart\CartItem;
use App\Domain\Exception\CartException;
use App\Domain\Pricing\DeliveryType;
use App\Domain\Pricing\Rules;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use JsonException;

final class CalculateCartRequest
{
    private const MAX_ITEMS = 50;
    private const MAX_QUANTITY = 99;
    private const MOSCOW = 'Europe/Moscow';

    public static function fromBody(string $body, Rules $rules, Clock $clock): CartCommand
    {
        if (trim($body) === '') {
            throw new InvalidJsonException('Тело запроса пустое.');
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidJsonException(
                'Некорректный JSON: '.$exception->getMessage(),
                0,
                $exception,
            );
        }

        if (! is_array($data)) {
            throw CartException::invalidRequest('Тело запроса должно быть JSON-объектом.');
        }

        if (array_is_list($data) && $data !== []) {
            throw CartException::invalidRequest('Тело запроса должно быть JSON-объектом.');
        }

        return new CartCommand(
            items: self::parseItems($data['items'] ?? null),
            registered: self::parseRegistered($data),
            promoCode: self::parsePromoCode($data),
            deliveryType: self::parseDeliveryType($data, $rules),
            now: self::parseNow($data, $clock),
        );
    }

    /**
     * @return list<CartItem>
     */
    private static function parseItems(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            self::invalid('Поле items должно быть непустым массивом.', 'items');
        }

        if (count($value) > self::MAX_ITEMS) {
            self::invalid(sprintf('В корзине не может быть больше %d строк.', self::MAX_ITEMS), 'items');
        }

        $items = [];

        foreach ($value as $index => $row) {
            $field = sprintf('items[%d]', $index);

            if (! is_array($row) || array_is_list($row)) {
                self::invalid('Каждая строка корзины должна быть объектом.', $field);
            }

            $productId = $row['product_id'] ?? null;

            if (! is_string($productId) || trim($productId) === '') {
                self::invalid('Поле product_id должно быть непустой строкой.', $field.'.product_id');
            }

            $productId = trim($productId);

            if (strlen($productId) > 64) {
                self::invalid('Поле product_id слишком длинное.', $field.'.product_id');
            }

            $quantity = $row['quantity'] ?? null;

            if (! is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
                self::invalid(
                    sprintf('Количество должно быть целым числом от 1 до %d.', self::MAX_QUANTITY),
                    $field.'.quantity',
                );
            }

            $items[] = new CartItem($productId, $quantity);
        }

        return $items;
    }

    private static function parseRegistered(array $data): bool
    {
        if (! array_key_exists('customer', $data) || $data['customer'] === null) {
            return false;
        }

        $customer = $data['customer'];

        if (! is_array($customer) || (array_is_list($customer) && $customer !== [])) {
            self::invalid('Поле customer должно быть объектом.', 'customer');
        }

        $registered = $customer['registered'] ?? false;

        if (! is_bool($registered)) {
            self::invalid('Поле customer.registered должно быть boolean.', 'customer.registered');
        }

        return $registered;
    }

    private static function parsePromoCode(array $data): ?string
    {
        if (! array_key_exists('promo_code', $data) || $data['promo_code'] === null) {
            return null;
        }

        if (! is_string($data['promo_code'])) {
            self::invalid('Поле promo_code должно быть строкой или null.', 'promo_code');
        }

        $code = trim($data['promo_code']);

        if ($code === '') {
            return null;
        }

        if (strlen($code) > 64) {
            self::invalid('Поле promo_code слишком длинное.', 'promo_code');
        }

        return strtoupper($code);
    }

    private static function parseDeliveryType(array $data, Rules $rules): DeliveryType
    {
        $value = array_key_exists('delivery', $data)
            ? $data['delivery']
            : DeliveryType::Standard->value;

        if (! is_string($value)) {
            self::invalid('Поле delivery должно быть строкой.', 'delivery');
        }

        $type = DeliveryType::tryFrom($value);

        if ($type === null || ! isset($rules->deliveryOptions[$value])) {
            self::invalid(
                sprintf(
                    'Неизвестный способ доставки «%s». Доступны: %s.',
                    $value,
                    implode(', ', array_keys($rules->deliveryOptions)),
                ),
                'delivery',
            );
        }

        return $type;
    }

    private static function parseNow(array $data, Clock $clock): DateTimeImmutable
    {
        $timeZone = new DateTimeZone(self::MOSCOW);

        if (! array_key_exists('now', $data) || $data['now'] === null) {
            return $clock->now()->setTimezone($timeZone);
        }

        if (! is_string($data['now']) || trim($data['now']) === '') {
            self::invalid('Поле now должно быть датой в формате ISO 8601.', 'now');
        }

        $value = trim($data['now']);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            self::assertValidDatePart($value);
            $valueToParse = $value.' 00:00:00';
            $timeZoneToUse = $timeZone;
        } elseif (preg_match(
            '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})?$/',
            $value,
        ) === 1) {
            self::assertValidDatePart(substr($value, 0, 10));
            $valueToParse = $value;
            $timeZoneToUse = preg_match('/(?:Z|[+-]\d{2}:\d{2})$/', $value) === 1
                ? null
                : $timeZone;
        } else {
            self::invalid('Поле now должно быть датой в формате ISO 8601.', 'now');
        }

        try {
            $parsed = $timeZoneToUse === null
                ? new DateTimeImmutable($valueToParse)
                : new DateTimeImmutable($valueToParse, $timeZoneToUse);
        } catch (Exception) {
            self::invalid('Поле now должно быть датой в формате ISO 8601.', 'now');
        }

        return $parsed->setTimezone($timeZone);
    }

    private static function assertValidDatePart(string $date): void
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        if (! checkdate($month, $day, $year)) {
            self::invalid('Поле now содержит некорректную дату.', 'now');
        }
    }

    private static function invalid(string $message, string $field): never
    {
        throw CartException::invalidRequest($message, ['field' => $field]);
    }
}
