# Orca X Delivery (PWA POD Driver)

Aplikasi PWA untuk driver PT Pro Energi: Proof of Delivery (selfie, P2H, foto bukti, tanda tangan, rute, antrean unggah offline).
Frontend Vue 3 + Vite. Backend: API OSPOD (Laravel, repo terpisah).

## Struktur

```
frontend/   Aplikasi PWA (Vue 3, Pinia, Vite, vite-plugin-pwa)
deploy/     Contoh konfigurasi nginx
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

## Variabel lingkungan (`VITE_*`)

Lihat `frontend/.env.example`. Nilai ditanam ke JS saat build, jadi **jangan isi rahasia**.
Rute truk memakai server demo publik secara default; untuk produksi pasang Valhalla sendiri (`VITE_VALHALLA_URL`).

## Catatan

- Service worker hanya men-cache shell aplikasi; respons API tidak di-cache. Offline ditangani antrean unggah.
- Model wajah (`frontend/public/models`, ±6 MB) di-cache saat pertama dipakai.
- Repo ini privat. Jangan commit `.env*` berisi nilai nyata.
