#!/bin/sh
# Auto-install Composer dependencies for bind-mounted Laravel source.
# Preserves backend/docker/entrypoint.sh from the developer.
set -eu
cd /var/www/html

if [ ! -f composer.json ] || [ ! -f composer.lock ]; then
  echo "composer.json / composer.lock missing in bind-mounted backend" >&2
  exit 1
fi

# Create writable Laravel folders on the host-mounted source tree.
mkdir -p vendor storage/framework/cache/data storage/framework/sessions \
  storage/framework/views storage/framework/testing storage/logs bootstrap/cache

# A shared lock prevents app, migrate, queue and scheduler from installing
# concurrently. The lock lives under the shared vendor directory.
exec 9>vendor/.composer-install.lock
flock 9
CURRENT_HASH="$(sha256sum composer.json composer.lock | sha256sum | awk '{print $1}')"
INSTALLED_HASH="$(cat vendor/.composer-lock-hash 2>/dev/null || true)"

if [ ! -f vendor/autoload.php ] || [ "$CURRENT_HASH" != "$INSTALLED_HASH" ]; then
  echo "Installing/updating Composer dependencies..."
  COMPOSER_ALLOW_SUPERUSER=1 composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader
  printf '%s\n' "$CURRENT_HASH" >vendor/.composer-lock-hash.tmp
  mv vendor/.composer-lock-hash.tmp vendor/.composer-lock-hash
else
  echo "Composer dependencies unchanged."
fi

flock -u 9
exec 9>&-

# Do NOT recursively chown storage/app: it is the DFS NFS mount.
chown -R www-data:www-data storage/framework storage/logs bootstrap/cache

# Run migrations ONCE per app container start/restart (not for queue/scheduler).
# The migration command is idempotent: Laravel skips already applied migrations.
# Clearing config cache first avoids using DB credentials cached from a prior start.
# PHP-FPM master must stay root; its pool workers use www-data.
if [ "${1:-}" = "php-fpm" ]; then
  echo "Clearing stale Laravel config cache..."
  su-exec www-data php artisan config:clear
  echo "Checking pending Laravel migrations..."
  su-exec www-data php artisan migrate --force --no-interaction
  echo "Laravel migrations ready. Starting PHP-FPM."
  exec /usr/local/bin/original-entrypoint "$@"
fi

# Queue and scheduler do not run migrations.
exec su-exec www-data /usr/local/bin/original-entrypoint "$@"
