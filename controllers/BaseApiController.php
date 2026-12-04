<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use yii\web\Controller;
use yii\web\Response;

abstract class BaseApiController extends Controller
{
    public $enableCsrfValidation = false;

    public function init(): void
    {
        parent::init();
        Yii::$app->response->format = Response::FORMAT_JSON;
    }

    /**
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    protected function error(string $code, string $message, array $details = []): array
    {
        return [
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
        ];
    }
}
