<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var string $content */

use yii\helpers\Html;
use yii\web\View;

$this->registerCssFile('@web/assets/app.css');
$this->registerJsFile('@web/assets/vue.global.prod.js', ['position' => View::POS_END]);
$this->registerJsFile('@web/assets/app.js', ['position' => View::POS_END]);

$this->beginPage();
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="SportCart — демонстрационная корзина магазина спортивного питания и мерча">
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head(); ?>
</head>
<body>
<?php $this->beginBody(); ?>
<?= $content ?>
<?php $this->endBody(); ?>
</body>
</html>
<?php $this->endPage(); ?>
