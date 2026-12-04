<?php

declare(strict_types=1);

namespace App\Http;

use App\Clock\Clock;
use App\Domain\Catalog\PromoCode;
use App\Domain\Exception\CartException;
use App\Domain\Pricing\CartCalculator;
use App\Domain\Pricing\DeliveryOption;
use App\Domain\Pricing\PaymentSplitter;
use App\Infrastructure\Config\Store;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

final readonly class Kernel
{
    public function __construct(
        private Store $store,
        private Clock $clock,
        private string $publicDirectory,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->dispatch($request);
        } catch (CartException $exception) {
            return Response::json(422, [
                'error' => [
                    'code' => $exception->errorCode(),
                    'message' => $exception->getMessage(),
                    'details' => $exception->details(),
                ],
            ]);
        } catch (InvalidJsonException $exception) {
            return Response::json(400, [
                'error' => [
                    'code' => 'INVALID_JSON',
                    'message' => $exception->getMessage(),
                    'details' => [],
                ],
            ]);
        } catch (Throwable $exception) {
            error_log((string) $exception);

            return Response::json(500, [
                'error' => [
                    'code' => 'INTERNAL_ERROR',
                    'message' => 'Внутренняя ошибка сервера.',
                    'details' => [],
                ],
            ]);
        }
    }

    private function dispatch(Request $request): Response
    {
        $method = $request->method;
        $path = $request->path;

        if ($path === '/') {
            if ($method !== 'GET') {
                return $this->methodNotAllowed(['GET']);
            }

            return Response::html($this->readPublicFile('index.html'));
        }

        if ($path === '/api/health') {
            if ($method !== 'GET') {
                return $this->methodNotAllowed(['GET']);
            }

            return Response::json(200, [
                'status' => 'ok',
                'time' => $this->now()->format(DATE_ATOM),
            ]);
        }

        if ($path === '/api/catalog') {
            if ($method !== 'GET') {
                return $this->methodNotAllowed(['GET']);
            }

            return Response::json(200, $this->catalogPayload());
        }

        if ($path === '/api/cart/calculate') {
            if ($method !== 'POST') {
                return $this->methodNotAllowed(['POST']);
            }

            $command = CalculateCartRequest::fromBody(
                $request->body,
                $this->store->rules,
                $this->clock,
            );

            $result = (new CartCalculator(
                $this->store->catalog,
                $this->store->rules,
                new PaymentSplitter(),
            ))->calculate($command);

            return Response::json(200, $result->toArray());
        }

        return Response::json(404, [
            'error' => [
                'code' => 'NOT_FOUND',
                'message' => 'Маршрут не найден.',
                'details' => [],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogPayload(): array
    {
        $now = $this->now();
        $categories = [];

        foreach ($this->store->catalog->categories as $category) {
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

        foreach ($this->store->catalog->sellableProducts() as $product) {
            $seller = $this->store->catalog->legalEntity($product->sellerId);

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

        foreach ($this->store->catalog->promoCodes as $promoCode) {
            $promoCodes[] = $this->promoCodePayload($promoCode, $now);
        }

        $delivery = [];

        foreach ($this->store->rules->deliveryOptions as $id => $option) {
            $delivery[$id] = $this->deliveryOptionPayload($option);
        }

        $legalEntities = [];

        foreach ($this->store->catalog->legalEntities as $entity) {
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
                'registered_discount_percent' => $this->store->rules->registeredDiscountPercent,
                'gift_threshold' => $this->store->rules->giftThreshold,
                'free_delivery_threshold' => $this->store->rules->freeDeliveryThreshold,
                'gift_product_id' => $this->store->rules->giftProductId,
                'delivery' => $delivery,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function promoCodePayload(PromoCode $promoCode, DateTimeImmutable $now): array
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
    private function deliveryOptionPayload(DeliveryOption $option): array
    {
        return [
            'title' => $option->title,
            'price' => $option->price,
        ];
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('Europe/Moscow'));
    }

    private function readPublicFile(string $name): string
    {
        $path = $this->publicDirectory.'/'.$name;
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new RuntimeException(sprintf('Cannot read public file «%s».', $path));
        }

        return $contents;
    }

    /**
     * @param list<string> $allowed
     */
    private function methodNotAllowed(array $allowed): Response
    {
        return Response::json(
            405,
            [
                'error' => [
                    'code' => 'METHOD_NOT_ALLOWED',
                    'message' => 'Метод не поддерживается.',
                    'details' => [],
                ],
            ],
            ['Allow' => implode(', ', $allowed)],
        );
    }
}
