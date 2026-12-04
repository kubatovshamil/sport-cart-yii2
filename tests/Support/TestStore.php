<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\Config\JsonStoreLoader;
use App\Infrastructure\Config\Store;

final class TestStore
{
    private static ?Store $store = null;

    public static function load(): Store
    {
        return self::$store ??= JsonStoreLoader::load(
            dirname(__DIR__, 2).'/config/catalog.json',
            dirname(__DIR__, 2).'/config/rules.json',
        );
    }
}
