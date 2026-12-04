<?php

declare(strict_types=1);

namespace app\controllers;

use App\Application\CatalogPresenter;
use App\Domain\Exception\CartException;
use App\Domain\Pricing\DeliveryType;
use app\models\CalculateCartForm;
use DateTimeImmutable;
use DateTimeZone;
use Yii;
use yii\web\BadRequestHttpException;

final class CartController extends BaseApiController
{
    /**
     * @return array<string, mixed>
     */
    public function actionCalculate(): array
    {
        if (! Yii::$app->request->getIsPost()) {
            return $this->methodNotAllowed(['POST']);
        }

        $request = Yii::$app->request;
        $rawBody = $request->getRawBody();

        if (trim($rawBody) === '') {
            Yii::$app->response->statusCode = 400;

            return $this->error('INVALID_JSON', 'Тело запроса пустое.');
        }

        try {
            $data = $request->post();
        } catch (BadRequestHttpException $exception) {
            Yii::$app->response->statusCode = 400;

            return $this->error('INVALID_JSON', 'Некорректный JSON: '.$exception->getMessage());
        }

        if (! is_array($data) || (array_is_list($data) && $data !== [])) {
            Yii::$app->response->statusCode = 422;

            return $this->error(
                'VALIDATION_ERROR',
                'Тело запроса должно быть JSON-объектом.',
                ['field' => 'body'],
            );
        }

        $customer = $data['customer'] ?? null;
        $registered = false;

        if ($customer !== null) {
            if (! is_array($customer) || (array_is_list($customer) && $customer !== [])) {
                Yii::$app->response->statusCode = 422;

                return $this->error(
                    'VALIDATION_ERROR',
                    'Поле customer должно быть объектом.',
                    ['field' => 'customer'],
                );
            }

            if (array_key_exists('registered', $customer)) {
                if (! is_bool($customer['registered'])) {
                    Yii::$app->response->statusCode = 422;

                    return $this->error(
                        'VALIDATION_ERROR',
                        'Поле customer.registered должно быть boolean.',
                        ['field' => 'customer.registered'],
                    );
                }

                $registered = $customer['registered'];
            }
        }

        $promoCode = $data['promo_code'] ?? null;

        if ($promoCode !== null && ! is_string($promoCode)) {
            Yii::$app->response->statusCode = 422;

            return $this->error(
                'VALIDATION_ERROR',
                'Поле promo_code должно быть строкой или null.',
                ['field' => 'promo_code'],
            );
        }

        $form = new CalculateCartForm();
        $form->load([
            'items' => $data['items'] ?? null,
            'registered' => $registered,
            'promoCode' => $promoCode,
            'delivery' => $data['delivery'] ?? DeliveryType::Standard->value,
            'now' => $data['now'] ?? null,
        ], '');

        if (! $form->validate()) {
            Yii::$app->response->statusCode = 422;

            return $this->validationError($form);
        }

        try {
            $result = Yii::$app->store->getCalculator()->calculate($form->toCommand());

            return $result->toArray();
        } catch (CartException $exception) {
            Yii::$app->response->statusCode = 422;

            return $this->error(
                $exception->errorCode(),
                $exception->getMessage(),
                $exception->details(),
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function actionCatalog(): array
    {
        if (! Yii::$app->request->getIsGet()) {
            return $this->methodNotAllowed(['GET']);
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));

        return (new CatalogPresenter())->present(
            Yii::$app->store->getCatalog(),
            Yii::$app->store->getRules(),
            $now,
        );
    }

    /**
     * @return array{status: string, time: string}
     */
    public function actionHealth(): array
    {
        if (! Yii::$app->request->getIsGet()) {
            return $this->methodNotAllowed(['GET']);
        }

        return [
            'status' => 'ok',
            'time' => (new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow')))->format(DATE_ATOM),
        ];
    }

    /**
     * @param list<string> $allowed
     * @return array<string, mixed>
     */
    private function methodNotAllowed(array $allowed): array
    {
        Yii::$app->response->statusCode = 405;
        Yii::$app->response->headers->set('Allow', implode(', ', $allowed));

        return $this->error('METHOD_NOT_ALLOWED', 'Метод не поддерживается.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validationError(CalculateCartForm $form): array
    {
        $errors = $form->getErrors();
        $attribute = array_key_first($errors);
        $message = $attribute === null
            ? 'Некорректные данные.'
            : ($errors[$attribute][0] ?? 'Некорректные данные.');

        return $this->error(
            'VALIDATION_ERROR',
            $message,
            ['field' => $this->fieldFor((string) $attribute)],
        );
    }

    private function fieldFor(string $attribute): string
    {
        return match ($attribute) {
            'promoCode' => 'promo_code',
            'registered' => 'customer.registered',
            default => $attribute,
        };
    }
}
