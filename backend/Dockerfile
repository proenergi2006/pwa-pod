# syntax=docker/dockerfile:1
# Laravel 12 / PHP 8.2 runtime. Source and vendor are in ./backend bind mount.
# Single image runs app, queue, scheduler, and one-off migrate.
FROM php:8.2-fpm-alpine

COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN install-php-extensions pdo_mysql gd zip bcmath intl exif opcache pcntl \
    && apk add --no-cache git unzip util-linux su-exec tzdata

ENV TZ=Asia/Jakarta
WORKDIR /var/www/html

# Keep the developer's PHP config and entrypoint behavior.
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/entrypoint.sh /usr/local/bin/original-entrypoint
COPY docker/entrypoint-composer.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint /usr/local/bin/original-entrypoint

# Wrapper uses root to install dependencies on the host bind mount and
# drops to www-data before the original developer entrypoint is executed.
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
