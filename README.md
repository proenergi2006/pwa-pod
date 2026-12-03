# Orca X Delivery (PWA POD Driver)

Aplikasi PWA untuk driver PT Pro Energi: Proof of Delivery (selfie, P2H, foto bukti, tanda tangan, rute, antrean unggah offline).
Frontend Vue 3 + Vite. Backend: API OSPOD (Laravel, repo terpisah).

## Struktur

```
frontend/            Aplikasi PWA (Vue 3, Pinia, Vite, vite-plugin-pwa) + Dockerfile
docker-compose.yml   Menjalankan PWA di Docker
deploy/              Contoh konfigurasi nginx (tanpa Docker, dan proxy HTTPS di host)
```

## Menjalankan (pengembangan)

Prasyarat: Node.js 20+ dan backend OSPOD berjalan.

```bash
cd frontend
cp .env.example .env
npm ci
POD_BACKEND=http://127.0.0.1:8001 npm run dev
```

Proxy Vite meneruskan `/api` dan `/storage` ke `POD_BACKEND`.

## Build & deploy produksi

```bash
cd frontend
cp .env.production.example .env.production   # sesuaikan nilainya
npm ci
npm run build                                # hasil: frontend/dist
```

1. Salin isi `frontend/dist` ke server (mis. `/var/www/pwa-pod/dist`).
2. Pasang nginx memakai `deploy/nginx.conf.example` (ganti domain/sertifikat/upstream).
3. Pastikan **HTTPS** aktif (kamera, GPS, dan service worker mensyaratkannya).
4. Backend OSPOD: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` = alamat publik (URL foto dibangun dari sini), `TRUSTED_PROXIES` mengikuti nginx.

Proxy Vite hanya berlaku di `dev`/`preview`; di produksi nginx yang meneruskan `/api` dan `/storage`.

## Deploy dengan Docker

Image dua tahap: Node membangun aplikasi, nginx melayani hasilnya dan meneruskan `/api` + `/storage` ke backend OSPOD.

```bash
cp .env.example .env        # isi BACKEND_URL dan (bila perlu) VITE_*
docker compose up -d --build
curl -s http://127.0.0.1:8080/healthz    # => ok
```

- Container mendengarkan HTTP di `127.0.0.1:${PWA_PORT:-8080}`. **HTTPS diterminasi di luar container** (nginx host/Traefik/Caddy); contoh: `deploy/nginx-host-proxy.conf.example`.
- `BACKEND_URL` (runtime) menentukan backend OSPOD; ganti lalu `docker compose up -d` tanpa build ulang. Nilai `VITE_*` ditanam saat build, jadi mengubahnya perlu `--build`.
- Di backend OSPOD, `TRUSTED_PROXIES` harus mencakup alamat container/proxy (jaringan Docker), `APP_URL` = alamat publik PWA, `APP_DEBUG=false`.
- Perbarui versi: `git pull && docker compose up -d --build`. Service worker membuat HP driver memuat versi baru otomatis.
- Rollback: tandai image sebelum update (`docker tag pwa-pod:latest pwa-pod:sebelumnya`).

## Variabel lingkungan (`VITE_*`)

Lihat `frontend/.env.example`. Nilai ditanam ke JS saat build, jadi **jangan isi rahasia**.
Rute truk memakai server demo publik secara default; untuk produksi pasang Valhalla sendiri (`VITE_VALHALLA_URL`).

## Catatan

- Service worker hanya men-cache shell aplikasi; respons API tidak di-cache. Offline ditangani antrean unggah.
- Model wajah (`frontend/public/models`, ±6 MB) di-cache saat pertama dipakai.
- Repo ini privat. Jangan commit `.env*` berisi nilai nyata.
