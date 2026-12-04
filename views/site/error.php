<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var Throwable|null $exception */

use yii\helpers\Html;

$this->title = 'SportCart — ошибка';
?>
<main class="layout" style="grid-template-columns: 1fr;">
    <section class="catalog">
        <div class="section-head">
            <div>
                <h1>Ошибка</h1>
                <p class="muted">Сервис не смог обработать запрос.</p>
            </div>
        </div>

        <div class="alert alert-error">
            <strong><?= Html::encode($exception?->getCode() ?: 'ERROR') ?></strong>
            <span><?= Html::encode($exception?->getMessage() ?: 'Что-то пошло не так.') ?></span>
        </div>

        <p style="margin-top: 18px;">
            <a class="link" href="/">Вернуться на главную</a>
        </p>
    </section>
</main>
