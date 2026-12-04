<?php

declare(strict_types=1);

use yii\caching\FileCache;
use yii\log\FileTarget;

return [
    'id' => 'sport-cart-console',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'app\commands',
    'aliases' => [
        '@app' => dirname(__DIR__),
        '@runtime' => dirname(__DIR__).'/runtime',
    ],
    'components' => [
        'cache' => [
            'class' => FileCache::class,
        ],
        'log' => [
            'targets' => [
                [
                    'class' => FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
    ],
];
