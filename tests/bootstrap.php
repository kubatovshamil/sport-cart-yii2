<?php

declare(strict_types=1);

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'test');

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/vendor/yiisoft/yii2/Yii.php';

$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__).'/web/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['REQUEST_URI'] = '/';

$config = require dirname(__DIR__).'/config/web.php';
$config['components']['request']['cookieValidationKey'] = 'test-cookie-validation-key';
$config['components']['request']['enableCsrfValidation'] = false;
$config['components']['log']['targets'] = [];

new yii\web\Application($config);

date_default_timezone_set('Europe/Moscow');
