#!/bin/sh
set -e
cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
  echo "APP_KEY wajib diisi. Buat dengan: echo \"base64:\$(openssl rand -base64 32)\"" >&2
  exit 1
fi

# Volume storage baru bisa kosong: pastikan struktur ada
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public storage/app/private bootstrap/cache

php artisan package:discover --ansi >/dev/null

# Cache config/event/view. route:cache sengaja TIDAK dipakai (routes/web.php memuat closure).
php artisan config:cache >/dev/null || echo "peringatan: config:cache gagal" >&2
php artisan event:cache  >/dev/null || echo "peringatan: event:cache gagal" >&2
php artisan view:cache   >/dev/null || echo "peringatan: view:cache gagal" >&2

exec "$@"
