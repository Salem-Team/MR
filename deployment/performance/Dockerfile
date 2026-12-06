FROM php:8.2-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    curl nginx supervisor \
    git unzip libzip-dev libpng-dev libonig-dev libicu-dev \
    libfreetype6-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql opcache pcntl gd intl zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default

COPY deployment/performance/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY deployment/performance/php-fpm-zz-perf.conf /usr/local/etc/php-fpm.d/zz-perf.conf
COPY deployment/performance/nginx-docker.conf /etc/nginx/sites-available/default
RUN ln -sf /etc/nginx/sites-available/default /etc/nginx/sites-enabled/default

WORKDIR /var/www/html

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --optimize \
    && export APP_KEY=$(php -r "echo 'base64:'.base64_encode(random_bytes(32));") \
    && php artisan package:discover --ansi --no-interaction \
    && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY deployment/performance/supervisord.conf /etc/supervisor/conf.d/perf.conf
COPY deployment/performance/entrypoint.sh /usr/local/bin/perf-entrypoint.sh
RUN chmod +x /usr/local/bin/perf-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/perf-entrypoint.sh"]
