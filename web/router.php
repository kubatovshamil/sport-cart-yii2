<?php

declare(strict_types=1);

// Router for the PHP built-in server: existing files are served as-is,
// everything else goes through the Yii2 front controller.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

    if (is_string($path) && $path !== '/' && is_file(__DIR__.$path)) {
        return false;
    }
}

require __DIR__.'/index.php';
