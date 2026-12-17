FROM serversideup/php:8.6-cli-alpine AS php-runtime

# Laravel uses Predis for the Redis cache.
USER root
ARG ALPINE_MIRROR=https://dl-3.alpinelinux.org/alpine
RUN cp /etc/apk/repositories /tmp/comora-apk-repositories \
    && sed -i "s|https://dl-cdn.alpinelinux.org/alpine|$ALPINE_MIRROR|g" /etc/apk/repositories \
    && install-php-extensions intl \
    && mv /tmp/comora-apk-repositories /etc/apk/repositories \
    && rm "$PHP_INI_DIR/conf.d/docker-php-ext-redis.ini"
USER www-data

FROM php-runtime AS laravel
WORKDIR /var/www/html

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-autoloader --no-scripts

COPY --chown=www-data:www-data . .
RUN mkdir -p storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/cache/locks \
        storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

FROM laravel AS admin
ENV APP_SURFACE=admin \
    APP_NAME="Comora Admin" \
    APP_LOCALE=vi
RUN php artisan filament:assets
EXPOSE 18474
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=18474", "--no-reload"]

FROM laravel AS app
ENV APP_NAME=Comora
EXPOSE 18473
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=18473", "--no-reload"]
