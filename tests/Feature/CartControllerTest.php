<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\Response;

final class CartControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Yii::$app->response->statusCode = 200;
        Yii::$app->response->format = Response::FORMAT_HTML;
        Yii::$app->response->headers->removeAll();
        Yii::$app->request->setBodyParams(null);
        Yii::$app->request->setRawBody('');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $_SERVER['REQUEST_URI'] = '/api/cart/calculate';
    }

    public function test_calculation_returns_full_breakdown(): void
    {
        $result = $this->runPost([
            'customer' => ['registered' => true],
            'items' => [
                ['product_id' => 'whey-90', 'quantity' => 2],
            ],
            'promo_code' => 'SPORT10',
            'delivery' => 'standard',
            'now' => '2026-12-15T12:00:00+03:00',
        ]);

        self::assertSame(200, Yii::$app->response->statusCode);
        self::assertSame(Response::FORMAT_JSON, Yii::$app->response->format);
        self::assertSame('RUB', $result['currency']);
        self::assertSame('2026-12-15T12:00:00+03:00', $result['calculated_at']);
        self::assertSame(5250, $result['summary']['total']);
        self::assertTrue($result['summary']['delivery']['free']);
        self::assertSame('gift-bar', $result['summary']['gift']['product_id']);
        self::assertSame('SPORT10', $result['promo_code']['code']);
        self::assertSame(700, $result['promo_code']['discount_amount']);
        self::assertCount(1, $result['payments']);
        self::assertSame(5250, $result['payments'][0]['amount']);
    }

    public function test_catalog_returns_products_and_active_promotions(): void
    {
        $result = $this->runGet('cart/catalog');

        self::assertSame(200, Yii::$app->response->statusCode);
        self::assertCount(6, $result['products']);
        self::assertCount(8, $result['categories']);
        self::assertSame(5, $result['rules']['registered_discount_percent']);

        $sport10 = array_values(array_filter(
            $result['promo_codes'],
            static fn (array $promo): bool => $promo['code'] === 'SPORT10',
        ));

        self::assertCount(1, $sport10);
        self::assertTrue($sport10[0]['active_now']);
    }

    public function test_health_endpoint(): void
    {
        $result = $this->runGet('cart/health');

        self::assertSame(200, Yii::$app->response->statusCode);
        self::assertSame('ok', $result['status']);
    }

    public function test_invalid_json_is_a_bad_request(): void
    {
        $result = $this->runPostRaw('{');

        self::assertSame(400, Yii::$app->response->statusCode);
        self::assertSame('INVALID_JSON', $result['error']['code']);
    }

    public function test_empty_body_is_a_bad_request(): void
    {
        $result = $this->runPostRaw('');

        self::assertSame(400, Yii::$app->response->statusCode);
        self::assertSame('INVALID_JSON', $result['error']['code']);
    }

    public function test_empty_cart_is_rejected(): void
    {
        $result = $this->runPost(['items' => []]);

        self::assertSame(422, Yii::$app->response->statusCode);
        self::assertSame('VALIDATION_ERROR', $result['error']['code']);
        self::assertSame('items', $result['error']['details']['field']);
    }

    public function test_invalid_quantity_is_rejected(): void
    {
        $result = $this->runPost([
            'items' => [['product_id' => 'whey-90', 'quantity' => '2']],
        ]);

        self::assertSame(422, Yii::$app->response->statusCode);
        self::assertSame('VALIDATION_ERROR', $result['error']['code']);
        self::assertSame('items', $result['error']['details']['field']);
    }

    public function test_unknown_product_is_rejected(): void
    {
        $result = $this->runPost([
            'items' => [['product_id' => 'missing', 'quantity' => 1]],
        ]);

        self::assertSame(422, Yii::$app->response->statusCode);
        self::assertSame('PRODUCT_NOT_FOUND', $result['error']['code']);
    }

    public function test_promo_min_order_error_is_returned(): void
    {
        $result = $this->runPost([
            'customer' => ['registered' => true],
            'items' => [['product_id' => 'whey-90', 'quantity' => 1]],
            'promo_code' => 'SPORT10',
        ]);

        self::assertSame(422, Yii::$app->response->statusCode);
        self::assertSame('PROMO_CODE_MIN_ORDER_NOT_REACHED', $result['error']['code']);
    }

    public function test_invalid_time_override_is_rejected(): void
    {
        $result = $this->runPost([
            'items' => [['product_id' => 'whey-90', 'quantity' => 1]],
            'now' => '2026-02-30T12:00:00+03:00',
        ]);

        self::assertSame(422, Yii::$app->response->statusCode);
        self::assertSame('VALIDATION_ERROR', $result['error']['code']);
        self::assertSame('now', $result['error']['details']['field']);
    }

    public function test_wrong_method_returns_405_and_allow_header(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Yii::$app->request->setRawBody('');
        Yii::$app->request->setBodyParams(null);

        $result = Yii::$app->runAction('cart/calculate');

        self::assertSame(405, Yii::$app->response->statusCode);
        self::assertSame('POST', Yii::$app->response->headers->get('Allow'));
        self::assertSame('METHOD_NOT_ALLOWED', $result['error']['code']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function runPost(array $payload): array
    {
        return $this->runPostRaw(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function runPostRaw(string $rawBody): array
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        Yii::$app->request->setRawBody($rawBody);
        Yii::$app->request->setBodyParams(null);

        return Yii::$app->runAction('cart/calculate');
    }

    /**
     * @return array<string, mixed>
     */
    private function runGet(string $route): array
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Yii::$app->request->setRawBody('');
        Yii::$app->request->setBodyParams(null);

        return Yii::$app->runAction($route);
    }
}
