# syntax=docker/dockerfile:1

FROM composer:2 AS composer

FROM php:8.5-fpm-alpine AS vendor

COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts

FROM php:8.5-fpm-alpine

# Xdebug is built as a shared extension. The official image already ships
# mbstring, opcache, dom/xml and unzip, which is everything else we need.
RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && apk del .build-deps \
    && rm -rf /tmp/pear

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=vendor /app/vendor /opt/vendor

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-sport-cart.ini
COPY docker/php/xdebug.ini /usr/local/etc/php/conf.d/99-xdebug.ini
COPY docker/php/entrypoint.sh /usr/local/bin/sport-cart-entrypoint
RUN chmod +x /usr/local/bin/sport-cart-entrypoint

WORKDIR /var/www/html

ENTRYPOINT ["sport-cart-entrypoint"]
CMD ["php-fpm"]
