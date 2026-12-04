<?php

declare(strict_types=1);

use app\components\StoreComponent;
use yii\log\FileTarget;
use yii\web\JsonParser;
use yii\web\Response;

$params = require __DIR__.'/params.php';

return [
    'id' => 'sport-cart',
    'name' => 'SportCart',
    'basePath' => dirname(__DIR__),
    'language' => 'ru-RU',
    'sourceLanguage' => 'en-US',
    'bootstrap' => ['log'],
    'aliases' => [
        '@app' => dirname(__DIR__),
        '@runtime' => dirname(__DIR__).'/runtime',
    ],
    'components' => [
        'request' => [
            'cookieValidationKey' => getenv('COOKIE_VALIDATION_KEY') ?: 'sport-cart-demo-cookie-key-change-me',
            'parsers' => [
                'application/json' => JsonParser::class,
            ],
        ],
        'response' => [
            'format' => Response::FORMAT_HTML,
            'charset' => 'UTF-8',
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                '' => 'site/index',
                'api/catalog' => 'cart/catalog',
                'api/cart/calculate' => 'cart/calculate',
                'api/health' => 'cart/health',
            ],
        ],
        'assetManager' => [
            'appendTimestamp' => true,
        ],
        'store' => [
            'class' => StoreComponent::class,
            'catalogPath' => $params['catalogPath'],
            'rulesPath' => $params['rulesPath'],
        ],
        'log' => [
            'traceLevel' => defined('YII_DEBUG') && YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
    ],
    'params' => $params,
];
