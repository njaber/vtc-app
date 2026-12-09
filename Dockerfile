# syntax=docker/dockerfile:1

FROM composer:2 AS composer

FROM php:8.4-fpm-alpine AS php_base

RUN apk add --no-cache icu-libs libpq \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql opcache \
    && apk del .build-deps

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY docker/php/conf.d/app.ini $PHP_INI_DIR/conf.d/zz-app.ini
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /app

FROM php_base AS app

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction

COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && composer run-script --no-dev post-install-cmd \
    && bin/console asset-map:compile \
    && chown -R www-data:www-data var

USER www-data

FROM nginx:1.27-alpine AS nginx

ENV PHP_FPM_HOST=php:9000 \
    MERCURE_HOST=mercure:80 \
    NGINX_PORT=80

COPY docker/nginx/default.conf.template /etc/nginx/templates/default.conf.template
COPY --from=app /app/public /app/public
