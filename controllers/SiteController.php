<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use yii\web\Controller;
use yii\web\HttpException;
use yii\web\Response;

final class SiteController extends Controller
{
    public function actionIndex(): string
    {
        $this->view->title = 'SportCart — расчёт корзины';

        return $this->render('index');
    }

    /**
     * @return array<string, mixed>|string
     */
    public function actionError(): array|string
    {
        $exception = Yii::$app->errorHandler->exception;
        $path = (string) Yii::$app->request->getPathInfo();

        if (str_starts_with($path, 'api/') || Yii::$app->request->getIsAjax()) {
            $status = $exception instanceof HttpException ? $exception->statusCode : 500;
            Yii::$app->response->format = Response::FORMAT_JSON;
            Yii::$app->response->statusCode = $status;

            $code = match ($status) {
                404 => 'NOT_FOUND',
                405 => 'METHOD_NOT_ALLOWED',
                default => 'HTTP_'.$status,
            };

            $message = match ($status) {
                404 => 'Маршрут не найден.',
                405 => 'Метод не поддерживается.',
                default => $exception?->getMessage() ?: 'Внутренняя ошибка сервера.',
            };

            return $this->apiError($code, $message);
        }

        return $this->render('error', [
            'exception' => $exception,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function apiError(string $code, string $message): array
    {
        return [
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => [],
            ],
        ];
    }
}
