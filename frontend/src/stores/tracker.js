import { defineStore } from 'pinia'
import { postLocationPings } from '../api/pod'
import { getPosition } from '../utils/geo'

/**
 * Pelacak lokasi driver (sumber "driver" untuk Monitoring Live TMS).
 * Berjalan di SEMUA halaman selama ada shipment berjalan (bukan hanya di layar detail), dan titik yang belum
 * terkirim disimpan di HP (localStorage) sehingga tidak hilang saat offline atau aplikasi ditutup.
 * Batasan PWA: hanya mencatat saat aplikasi terbuka & layar menyala (tidak ada pelacakan latar belakang).
 */
const K_SID = 'pod_track_sid'
const K_BUF = 'pod_track_buf'
const K_AT = 'pod_track_at'
const INTERVAL_MS = 20000
const FLUSH_AT = 3
const MAX_BUF = 500
const MAX_AGE_MS = 24 * 3600 * 1000 // pengaman: berhenti sendiri bila lupa dimatikan

const read = (k, d) => { try { return JSON.parse(localStorage.getItem(k) || 'null') ?? d } catch { return d } }
const write = (k, v) => { try { v == null ? localStorage.removeItem(k) : localStorage.setItem(k, JSON.stringify(v)) } catch { /* penyimpanan penuh/diblokir */ } }

let timer = null
let flushing = false

export const useTracker = defineStore('tracker', {
  state: () => ({ shipmentId: read(K_SID, null), pending: (read(K_BUF, []) || []).length }),
  actions: {
    /** Dipanggil saat aplikasi dibuka: lanjutkan pelacakan yang tadi berjalan & kirim titik yang tertinggal. */
    resume() {
      if (!this.shipmentId) return
      if (Date.now() - (read(K_AT, 0) || 0) > MAX_AGE_MS) return this.stop()
      this.ensureTimer()
      this.flush()
    },
    start(id) {
      if (!id) return
      id = String(id)
      if (this.shipmentId && this.shipmentId !== id) this.flush() // sisa titik shipment sebelumnya dikirim dulu
      if (this.shipmentId !== id) write(K_AT, Date.now())
      this.shipmentId = id
      write(K_SID, id)
      this.ensureTimer()
    },
    /** Berhenti bila id cocok (atau tanpa id = paksa). Sisa titik tetap dicoba dikirim. */
    async stop(id) {
      if (id != null && String(id) !== this.shipmentId) return
      clearInterval(timer); timer = null
      await this.flush()
      this.shipmentId = null
      write(K_SID, null); write(K_AT, null)
    },
    ensureTimer() {
      if (!timer) timer = setInterval(() => this.sample(), INTERVAL_MS)
    },
    async sample() {
      if (!this.shipmentId || document.visibilityState !== 'visible') return
      const p = await getPosition(8000)
      if (!p) return
      const buf = read(K_BUF, [])
      buf.push({ sid: this.shipmentId, point: { latitude: p.latitude, longitude: p.longitude, accuracy_m: p.accuracy_m, ...(p.speed_kmh == null ? {} : { speed_kmh: p.speed_kmh }), recorded_at: new Date().toISOString() } })
      const trimmed = buf.slice(-MAX_BUF)
      write(K_BUF, trimmed)
      this.pending = trimmed.length
      if (trimmed.length >= FLUSH_AT) this.flush()
    },
    async flush() {
      if (flushing || navigator.onLine === false) return
      let buf = read(K_BUF, [])
      if (!buf.length) return
      flushing = true
      try {
        // satu permintaan per shipment (maks 200 titik), urut seperti direkam
        const sid = buf[0].sid
        const batch = buf.filter((b) => b.sid === sid).slice(0, 200)
        try {
          await postLocationPings(sid, batch.map((b) => b.point))
          buf = read(K_BUF, []).filter((b) => !batch.some((x) => x.point.recorded_at === b.point.recorded_at && x.sid === b.sid))
        } catch (e) {
          // shipment sudah selesai/tidak ada lagi di server (403/404/422): buang agar tidak mengulang selamanya
          if ([403, 404, 422].includes(e?.response?.status)) buf = read(K_BUF, []).filter((b) => b.sid !== sid)
          else return
        }
        write(K_BUF, buf)
        this.pending = buf.length
      } finally {
        flushing = false
      }
    },
    /** Saat logout: kirim yang sempat, lalu hapus semuanya agar tidak bocor ke driver berikutnya di HP yang sama. */
    async reset() {
      clearInterval(timer); timer = null
      await Promise.race([this.flush(), new Promise((r) => setTimeout(r, 2000))])
      this.shipmentId = null; this.pending = 0
      write(K_SID, null); write(K_BUF, null); write(K_AT, null)
    },
  },
})

let wired = false
/** Panggil sekali setelah login/aplikasi terbuka: sambungkan pemicu kirim & lanjutkan pelacakan yang tertunda. */
export function initTracker() {
  const t = useTracker()
  if (!wired) {
    wired = true
    // Layar dikunci / aplikasi ke latar belakang / jaringan kembali: kirim sisa titik.
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') t.flush() })
    window.addEventListener('online', () => t.flush())
  }
  t.resume()
  return t
}
