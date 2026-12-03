import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'
import { readFileSync } from 'node:fs'

const pkg = JSON.parse(readFileSync(new URL('./package.json', import.meta.url), 'utf8'))

const BACKEND = process.env.POD_BACKEND || 'http://127.0.0.1:8001'
// Teruskan IP klien asli lewat X-Forwarded-For. Opsi `xfwd` bawaan menambahkan peer dalam bentuk
// IPv6-mapped ("::ffff:127.0.0.1") yang tidak cocok dengan TRUSTED_PROXIES=127.0.0.1 di backend,
// sehingga semua klien kembali berbagi satu IP (dan satu kuota throttle). Normalkan dulu.
function forwardClientIp(proxy) {
  proxy.on('proxyReq', (proxyReq, req) => {
    const peer = (req.socket.remoteAddress || '').replace(/^::ffff:/, '')
    const prev = req.headers['x-forwarded-for']
    if (peer) proxyReq.setHeader('x-forwarded-for', prev ? `${prev}, ${peer}` : peer)
  })
}
const proxyCfg = () => ({
  '/api': { target: BACKEND, changeOrigin: true, configure: forwardClientIp },
  '/storage': { target: BACKEND, changeOrigin: true, configure: forwardClientIp },
})

const BUILD_ID = new Date().toLocaleString('sv-SE', { timeZone: 'Asia/Jakarta' }).slice(0, 16)

export default defineConfig({
  define: { __BUILD_ID__: JSON.stringify(BUILD_ID), __APP_VERSION__: JSON.stringify(pkg.version.split('.').slice(0, 2).join('.')) },
  plugins: [
    vue(),
    VitePWA({
      registerType: 'autoUpdate',
      injectRegister: false, // didaftarkan manual di main.js agar halaman reload otomatis saat versi baru aktif
      includeAssets: ['icons/*.png', 'logo-proenergi.png'],
      manifest: {
        name: 'Orca X Delivery',
        short_name: 'Orca X',
        description: 'Proof of Delivery driver PT Pro Energi',
        lang: 'id',
        theme_color: '#071333',
        background_color: '#071333',
        display: 'standalone',
        orientation: 'portrait',
        start_url: '/',
        icons: [
          // 'any' = ikon biasa; 'maskable' = dengan ruang aman agar tidak terpotong lingkaran/squircle Android.
          { src: 'icons/icon-192.png', sizes: '192x192', type: 'image/png', purpose: 'any' },
          { src: 'icons/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'any' },
          { src: 'icons/maskable-192.png', sizes: '192x192', type: 'image/png', purpose: 'maskable' },
          { src: 'icons/maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
      workbox: {
        // Shell aplikasi di-cache; API TIDAK di-cache oleh service worker
        // (data shipment harus selalu segar; offline ditangani antrean upload).
        skipWaiting: true,
        clientsClaim: true,
        cleanupOutdatedCaches: true,
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/api\//],
        maximumFileSizeToCacheInBytes: 3 * 1024 * 1024,
        // Model wajah (~6 MB) tidak di-precache; disimpan saat pertama dipakai agar instal awal tetap ringan.
        runtimeCaching: [{ urlPattern: /\/models\//, handler: 'CacheFirst', options: { cacheName: 'face-models', expiration: { maxEntries: 10 } } }],
      },
    }),
  ],
  // /api dan /storage diteruskan ke backend OSPOD agar HP cukup membuka satu alamat HTTPS
  // (tidak ada mixed content, dan URL foto berbasis localhost tetap terbuka).
  server: { host: true, proxy: proxyCfg(), allowedHosts: ['.trycloudflare.com'] },
  preview: { host: true, port: 5198, proxy: proxyCfg(), allowedHosts: ['.trycloudflare.com'] },
})
