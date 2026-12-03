# syntax=docker/dockerfile:1
# Backend OSPOD (Laravel 12, PHP 8.2). Satu image dipakai untuk 4 peran lewat perintah:
#   php-fpm (app) · php artisan queue:work · php artisan schedule:work · php artisan migrate --force
FROM php:8.2-fpm-alpine

COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# gd/zip/intl/exif dibutuhkan dompdf & pengolahan foto; pcntl untuk queue worker
RUN install-php-extensions pdo_mysql gd zip bcmath intl exif opcache pcntl

WORKDIR /var/www/html

# Dependensi dahulu (cache layer), tanpa skrip karena aplikasi belum disalin
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/framework/testing \
             storage/logs storage/app/public storage/app/private bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
