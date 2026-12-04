#!/bin/sh

set -eu

cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
    if [ -d /opt/vendor ]; then
        echo "==> Seeding vendor volume from image"
        mkdir -p vendor
        cp -a /opt/vendor/. vendor/
    else
        echo "==> Installing Composer dependencies"
        XDEBUG_MODE=off composer install --no-interaction --prefer-dist --no-progress
    fi
fi

mkdir -p runtime/logs
touch runtime/logs/xdebug.log
chown -R www-data:www-data runtime
chmod -R ug+rwX runtime

exec "$@"
