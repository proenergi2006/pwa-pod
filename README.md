# Orca X Delivery (PWA POD Driver)

Aplikasi PWA untuk driver PT Pro Energi: Proof of Delivery (selfie, P2H, foto bukti, tanda tangan, rute, antrean unggah offline).
Frontend Vue 3 + Vite. Backend API OSPOD (Laravel 12, PHP 8.2) ada di folder `backend/`.

## Struktur

```
frontend/            Aplikasi PWA (Vue 3, Pinia, Vite, vite-plugin-pwa) + Dockerfile
backend/             API OSPOD (Laravel 12) + Dockerfile + docker/ (nginx, php.ini, entrypoint)
docker-compose.yml   PWA + backend + MySQL + migrasi + queue + scheduler
deploy/              Contoh nginx (tanpa Docker, dan proxy HTTPS di host)
```

## Arsitektur (Docker)

```
HP driver ──HTTPS──> nginx host ──> pwa (nginx, :8080 loopback)
                                      ├─ /            berkas PWA
                                      └─ /api,/storage ──> web (nginx) ──> app (php-fpm) ──> mysql (pod_db)
                                                                             └──────────────> SYOP "proenergi" (EKSTERNAL, hanya baca)
queue (queue:work) · scheduler (schedule:work) · migrate (sekali jalan sebelum app)
```

Backend memakai **dua database**: `pod_db` (tulis, MySQL dalam compose) dan `proenergi` (SYOP, **hanya baca**, server eksternal; pakai akun yang hanya punya hak `SELECT`).

## Deploy dengan Docker

Prasyarat di server: Docker + Compose v2, nginx/Traefik/Caddy untuk HTTPS, dan akses jaringan ke database SYOP.

```bash
git clone https://github.com/proenergi2006/pwa-pod.git && cd pwa-pod
cp .env.example .env
#  isi: APP_URL, APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD, DB_OPERATIONAL_* (dan TMS_* bila dipakai)
#  APP_KEY:  echo "base64:$(openssl rand -base64 32)"   (simpan, jangan diganti setelah ada data)
docker compose up -d --build
docker compose ps
curl -s http://127.0.0.1:8080/healthz      # => ok  (PWA)
docker compose exec pwa wget -qSO- http://web/up 2>&1 | head -n 1   # backend: HTTP/1.1 200 OK
```

Lalu pasang HTTPS di nginx host: `deploy/nginx-host-proxy.conf.example`.

- `migrate` berjalan sekali dan harus selesai sebelum `app`, `queue`, `scheduler` start (otomatis). Lihat: `docker compose logs migrate`.
- Log aplikasi ke stderr: `docker compose logs -f app queue`.
- Foto/dokumen unggahan ada di volume `app_storage`; data MySQL di volume `mysql_data`. **Cadangkan keduanya**:
  ```bash
  docker compose exec mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction "$MYSQL_DATABASE"' > pod_db_$(date +%F).sql
  docker run --rm -v pwa-pod_app_storage:/s -v "$PWD":/b alpine tar czf /b/storage_$(date +%F).tgz -C /s .
  ```
  (nama volume diawali nama folder proyek; cek `docker volume ls`.)
- Perbarui versi: `git pull && docker compose up -d --build`. Migrasi baru berjalan otomatis; service worker membuat HP driver memuat versi baru.
- Rollback cepat: `docker tag pod-api:latest pod-api:sebelumnya` dan `docker tag pwa-pod:latest pwa-pod:sebelumnya` sebelum update.
- Nilai `VITE_*` ditanam saat build; mengubahnya perlu `--build`.
- Integrasi TMS: TMS memanggil `/api/tms/...` lewat domain PWA ini; atur `TMS_API_KEY` dan `TMS_ALLOWED_IPS`.

> Catatan: `TRUSTED_PROXIES=*` dipakai di compose karena backend hanya dijangkau container `pwa`/`web` (tanpa port publik). Jangan membuka port backend ke publik.

## Menjalankan (pengembangan, tanpa Docker)

Prasyarat: Node.js 20+, PHP 8.2 + Composer, MySQL.

```bash
# backend
cd backend && cp .env.example .env && composer install && php artisan key:generate && php artisan migrate
php artisan serve --port=8001
# frontend
cd ../frontend && cp .env.example .env && npm ci
POD_BACKEND=http://127.0.0.1:8001 npm run dev
```

Proxy Vite meneruskan `/api` dan `/storage` ke `POD_BACKEND` (hanya untuk `dev`/`preview`).

## Deploy PWA saja (tanpa Docker)

```bash
cd frontend
cp .env.production.example .env.production   # sesuaikan nilainya
npm ci && npm run build                      # hasil: frontend/dist
```

Salin `frontend/dist` ke server dan pasang nginx dengan `deploy/nginx.conf.example`. HTTPS wajib (kamera, GPS, service worker).

## Variabel `VITE_*`

Lihat `frontend/.env.example`. Nilai ditanam ke JS saat build, jadi **jangan isi rahasia**.
Rute truk memakai server demo publik secara default; untuk produksi pasang Valhalla sendiri (`VITE_VALHALLA_URL`).

## Catatan

- Service worker hanya men-cache shell aplikasi; respons API tidak di-cache. Offline ditangani antrean unggah.
- Model wajah (`frontend/public/models`, ±6 MB) di-cache saat pertama dipakai.
- `routes/web.php` memuat closure, sehingga `route:cache` tidak dipakai di container.
- Repo ini privat. Jangan commit `.env*` berisi nilai nyata.
