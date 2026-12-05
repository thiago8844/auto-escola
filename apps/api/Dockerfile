FROM php:8.4-apache AS runtime

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite \
    && sed -i 's@DocumentRoot /var/www/html@DocumentRoot /app/public@' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' '<Directory /app/public>' '    AllowOverride All' '    Require all granted' '</Directory>' \
        > /etc/apache2/conf-available/auto-escola.conf \
    && a2enconf auto-escola

WORKDIR /app

FROM runtime AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --no-autoloader

COPY . .
RUN mkdir -p bootstrap/cache \
    && composer dump-autoload --no-dev --classmap-authoritative --no-interaction

FROM runtime

COPY --from=build /app /app
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/cache/locks storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache
