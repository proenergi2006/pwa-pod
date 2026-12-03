// Fix terakhir yang diketahui aplikasi (dari peta yang memantau posisi, atau pengambilan sebelumnya).
let lastFix = null
const FRESH_MS = 30_000, STALE_OK_MS = 120_000
export function rememberPosition(p) {
  if (p) lastFix = { pos: p, t: Date.now() }
}

// coords.speed dalam m/s (null bila tidak tersedia) -> km/jam, hanya dipakai pada pelacakan (bukan tahap).
export const kmh = (ms) => (typeof ms === 'number' && Number.isFinite(ms) && ms >= 0 ? { speed_kmh: Math.round(ms * 36) / 10 } : {})

function once(opts) {
  return new Promise((resolve) => {
    if (!navigator.geolocation) return resolve(null)
    let done = false
    const finish = (v) => { if (!done) { done = true; clearTimeout(guard); resolve(v) } }
    // Pengaman: sebagian browser (mis. iOS Safari) kadang tidak pernah memanggil callback sama sekali.
    const guard = setTimeout(() => finish(null), (opts.timeout || 10000) + 1000)
    navigator.geolocation.getCurrentPosition(
      (p) => finish({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy_m: p.coords.accuracy, ...kmh(p.coords.speed) }),
      () => finish(null),
      opts,
    )
  })
}

/**
 * Posisi saat ini, dibuat tahan lambat/gagalnya GPS (HP sering butuh >10 dtk di dalam gedung):
 *  1) pakai fix yang masih segar (<30 dtk) dari pemantauan peta -> instan, tanpa menunggu GPS;
 *  2) minta fix akurasi tinggi (singkat), lalu cadangan akurasi rendah dari cache sistem;
 *  3) terakhir, fix lama (<2 menit) lebih baik daripada memblokir driver; lebih tua dari itu -> null.
 * Resolve null (tidak melempar) bila semuanya gagal.
 */
export async function getPosition(timeout = 7000) {
  const now = Date.now()
  if (lastFix && now - lastFix.t < FRESH_MS) return lastFix.pos
  const hi = await once({ enableHighAccuracy: true, timeout, maximumAge: 15000 })
  if (hi) { rememberPosition(hi); return hi }
  const lo = await once({ enableHighAccuracy: false, timeout: 6000, maximumAge: 120000 })
  if (lo) { rememberPosition(lo); return lo }
  return lastFix && Date.now() - lastFix.t < STALE_OK_MS ? lastFix.pos : null
}

/**
 * Posisi "secukupnya" untuk data PENDAMPING (lokasi foto/tanda tangan): tidak boleh menahan driver.
 * Pakai fix terakhir bila masih <2 menit; selain itu satu percobaan singkat (2,5 dtk) lalu menyerah (null).
 * Untuk keputusan yang bergantung posisi (tahap & radius, SOS) tetap pakai getPosition().
 */
export async function getPositionQuick() {
  if (lastFix && Date.now() - lastFix.t < STALE_OK_MS) return lastFix.pos
  const p = await once({ enableHighAccuracy: false, timeout: 2500, maximumAge: 120000 })
  if (p) rememberPosition(p)
  return p
}

export function mapsDirectionsUrl(lat, lng) {
  return `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}&travelmode=driving`
}

/** Kompres foto ke JPEG maks 1600px sebelum upload (hemat data driver). */
export async function compressImage(file, maxSide = 1600, quality = 0.8) {
  const bmp = await createImageBitmap(file)
  const scale = Math.min(1, maxSide / Math.max(bmp.width, bmp.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(bmp.width * scale)
  canvas.height = Math.round(bmp.height * scale)
  canvas.getContext('2d').drawImage(bmp, 0, 0, canvas.width, canvas.height)
  return new Promise((res) => canvas.toBlob(res, 'image/jpeg', quality))
}

export const fmtWib = (iso) =>
  iso
    ? new Date(iso).toLocaleString('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
      })
    : '-'

/** URL media dari API berbasis APP_URL (mis. http://localhost:8001/storage/..).
 *  Jadikan relatif agar lewat proxy / origin yang sama dan tidak rusak di HP. */
export function assetUrl(u) {
  if (!u) return u
  try { const p = new URL(u, location.href); return p.pathname.startsWith('/storage/') ? p.pathname : u } catch { return u }
}

/** Jarak garis lurus (meter) antara dua koordinat — haversine. */
export function distanceMeters(lat1, lng1, lat2, lng2) {
  const R = 6371000, rad = (d) => (d * Math.PI) / 180
  const dLat = rad(lat2 - lat1), dLng = rad(lng2 - lng1)
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLng / 2) ** 2
  return 2 * R * Math.asin(Math.sqrt(a))
}

export const fmtDistance = (m) => (m < 1000 ? `${Math.round(m)} m` : `${(m / 1000).toFixed(m < 10000 ? 1 : 0)} km`)

/** Koordinat dari API bisa string/null; kembalikan {lat,lng} valid atau null. */
export function toPoint(loc) {
  if (!loc) return null
  const lat = Number(loc.latitude), lng = Number(loc.longitude)
  if (loc.latitude == null || loc.longitude == null || !Number.isFinite(lat) || !Number.isFinite(lng)) return null
  if (lat === 0 && lng === 0) return null
  return { lat, lng, nama: loc.nama || '' }
}

export function fmtDuration(sec) {
  const m = Math.max(1, Math.round(sec / 60))
  if (m < 60) return `${m} mnt`
  const h = Math.floor(m / 60), r = m % 60
  return r ? `${h} j ${r} mnt` : `${h} j`
}

// ---------------------------------------------------------------------------
// Geofence (aturan revisi): tahap sampai/selesai di depot & lokasi bongkar hanya boleh
// bila driver berada di dalam radius lokasi. Radius dapat diubah lewat VITE_GEOFENCE_RADIUS_M.
// ---------------------------------------------------------------------------
// SAKLAR aturan radius: DIMATIKAN secara default (keputusan sementara). Nyalakan dengan VITE_GEOFENCE_ENABLED=true
// di frontend/.env lalu build ulang. Bila mati: tahap sampai/selesai tidak dicek jarak, keterangan radius & lingkaran peta disembunyikan.
export const GEOFENCE_ON = import.meta.env.VITE_GEOFENCE_ENABLED === 'true'
export const GEOFENCE_M = Number(import.meta.env.VITE_GEOFENCE_RADIUS_M) || 200
const ACC_CAP = 100 // toleransi akurasi GPS: paling banyak 100 m boleh "dikurangkan" dari jarak
const ACC_MAX = 150 // akurasi lebih buruk (mis. lokasi dari WiFi/menara) dianggap tidak andal -> tidak boleh lanjut

/**
 * @param pos     {latitude, longitude, accuracy_m} | null
 * @param target  {lat, lng} | null  (null = koordinat lokasi belum ada di data -> radius tidak bisa diperiksa)
 * @returns {state: 'no-target'|'wait'|'weak'|'inside'|'outside', dist?, acc?}
 */
export function evalGeofence(pos, target, radius = GEOFENCE_M) {
  if (!target) return { state: 'no-target' }
  if (!pos) return { state: 'wait' }
  const dist = distanceMeters(pos.latitude, pos.longitude, target.lat, target.lng)
  const acc = Number(pos.accuracy_m) || 0
  if (acc > ACC_MAX) return { state: 'weak', dist, acc }
  const effective = Math.max(0, dist - Math.min(acc, ACC_CAP))
  return { state: effective <= radius ? 'inside' : 'outside', dist, acc }
}
