import { ref, computed } from 'vue'
import { returnDue } from '../utils/status'

/**
 * Pengingat istirahat pengemudi (client-side).
 *  - Menghitung waktu MENYETIR berkelanjutan sejak istirahat terakhir yang memenuhi syarat (>= REST_MIN menit).
 *  - Menyetir = ruas perjalanan: mulai -> sampai lokasi loading, selesai loading -> sampai lokasi customer, dan
 *    P2H pulang -> sampai di pool (perjalanan pulang). Waktu muat/bongkar di lokasi tidak dihitung menyetir.
 *  - Notifikasi tiap kelipatan 1 jam; mulai LIMIT_H (4 jam) bersifat WAJIB istirahat dan terus berulang tiap jam.
 * Batasan PWA: pengingat hanya bisa berbunyi saat aplikasi hidup. Pengingat andal di latar belakang butuh Web Push dari server.
 * Data jeda hanya tersimpan di HP ini (belum dikirim ke server).
 */
export const LIMIT_H = 4
export const REST_MIN = 15
const HOUR = 3600000, MIN = 60000
const read = (k, d) => { try { return JSON.parse(localStorage.getItem(k)) ?? d } catch { return d } }
const write = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)) } catch { /* penuh/diblokir */ } }

const now = ref(Date.now())
const session = ref(read('pod_drive_session', null)) // { id, nomor, t: {...ms} }
const breaks = ref(read('pod_drive_breaks', {})) // { [id]: [{ s, e|null }] }
const notified = ref(read('pod_drive_notified', {}))
const alert = ref(null) // { level: 'info'|'must', hours, text, id }
let timer = null, fast = null
// Selama istirahat, jam berdetak tiap detik agar timer terlihat hidup (di luar itu cukup tiap 15 dtk).
const startFast = () => { if (!fast) fast = setInterval(() => (now.value = Date.now()), 1000) }
const stopFast = () => { clearInterval(fast); fast = null }

const ms = (iso) => (iso ? new Date(iso).getTime() : null)
const stepTime = (s, status) => ms((s.progress || []).find((p) => p.status === status)?.waktu)

/** Dipanggil saat data shipment dimuat (Beranda/Detail) agar penghitung tahu tahap & waktunya. */
function sync(s) {
  if (!s) return
  const t = { mulai: stepTime(s, 'mulai'), tiba_terminal: stepTime(s, 'tiba_terminal'), selesai_muat: stepTime(s, 'selesai_muat'), tiba_customer: stepTime(s, 'tiba_customer'), selesai: stepTime(s, 'selesai'), p2h_pulang: ms(s.p2h_pulang?.recorded_at), sampai_pool: stepTime(s, 'sampai_pool') }
  const finished = s.status === 'sampai_pool' || (s.status === 'selesai' && !returnDue(s)) // sampai di pool / riwayat lama: tidak ada lagi perjalanan
  if (finished || !t.mulai && !t.selesai) { if (session.value?.id === s.id_dsd) { session.value = null; write('pod_drive_session', null) } return }
  session.value = { id: s.id_dsd, nomor: s.nomor_do, t }
  write('pod_drive_session', session.value)
}

function segments(t, upTo) {
  const out = []
  if (t.mulai) out.push([t.mulai, t.tiba_terminal ?? upTo])
  if (t.selesai_muat) out.push([t.selesai_muat, t.tiba_customer ?? upTo])
  if (t.p2h_pulang) out.push([t.p2h_pulang, t.sampai_pool ?? upTo]) // pulang: mulai menyetir setelah P2H pulang, berakhir di pool
  return out
}
const overlap = (a0, a1, b0, b1) => Math.max(0, Math.min(a1, b1) - Math.max(a0, b0))

const myBreaks = computed(() => (session.value ? breaks.value[session.value.id] || [] : []))
const onBreak = computed(() => myBreaks.value.find((b) => b.e == null) || null)
const lastRestEnd = computed(() => myBreaks.value.filter((b) => b.e && b.e - b.s >= REST_MIN * MIN).reduce((m, b) => Math.max(m, b.e), 0))
const active = computed(() => !!session.value)
const driveMs = computed(() => {
  const ses = session.value
  if (!ses) return 0
  const t = now.value, from = lastRestEnd.value
  let total = 0
  for (const [s0, e0] of segments(ses.t, t)) {
    total += overlap(s0, e0, from, t)
    for (const b of myBreaks.value) total -= overlap(Math.max(s0, from), e0, b.s, b.e ?? t) // jeda yang belum memenuhi syarat tetap tidak dihitung menyetir
  }
  return Math.max(0, total)
})
const hours = computed(() => Math.floor(driveMs.value / HOUR))
const remainingMs = computed(() => Math.max(0, LIMIT_H * HOUR - driveMs.value))
const breakMs = computed(() => (onBreak.value ? Math.max(0, now.value - onBreak.value.s) : 0))

function startBreak() {
  if (!session.value || onBreak.value) return
  const id = session.value.id
  breaks.value = { ...breaks.value, [id]: [...(breaks.value[id] || []), { s: Date.now(), e: null }] }
  write('pod_drive_breaks', breaks.value); alert.value = null
  now.value = Date.now(); startFast()
}
function endBreak() {
  if (!session.value || !onBreak.value) return
  const id = session.value.id
  breaks.value = { ...breaks.value, [id]: breaks.value[id].map((b) => (b.e == null ? { ...b, e: Date.now() } : b)) }
  write('pod_drive_breaks', breaks.value)
  stopFast(); now.value = Date.now()
}

function notify(title, body) {
  navigator.vibrate?.(title.startsWith('WAJIB') ? [300, 120, 300, 120, 300] : [120, 80, 120])
  if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return
  const opts = { body, tag: 'pod-rest', renotify: true, requireInteraction: title.startsWith('WAJIB'), icon: '/icons/icon-192.png', vibrate: [200, 100, 200] }
  // Lewat service worker (andal saat app di latar belakang); bila SW tidak ada/terlambat (>1,5 dtk), pakai Notification langsung.
  const viaSw = navigator.serviceWorker
    ? Promise.race([navigator.serviceWorker.ready, new Promise((_, rej) => setTimeout(() => rej(new Error('no-sw')), 1500))])
    : Promise.reject(new Error('no-sw'))
  viaSw.then((r) => r.showNotification(title, opts)).catch(() => { try { new Notification(title, opts) } catch { /* abaikan */ } })
}

function check() {
  now.value = Date.now()
  if (!session.value || onBreak.value) return
  const h = hours.value
  if (h < 1) return
  const key = `${session.value.id}:${lastRestEnd.value}`
  if ((notified.value[key] || 0) >= h) return // jam ini sudah diingatkan
  notified.value = { ...notified.value, [key]: h }; write('pod_drive_notified', notified.value)
  const must = h >= LIMIT_H
  const text = must
    ? `Anda sudah menyetir ${h} jam tanpa istirahat. Berhenti di tempat aman dan istirahat sekarang.`
    : `Anda sudah menyetir ${h} jam. Istirahat wajib setelah ${LIMIT_H} jam menyetir.`
  alert.value = { level: must ? 'must' : 'info', hours: h, text, id: session.value.id }
  notify(must ? `WAJIB istirahat — ${h} jam menyetir` : `Pengingat: ${h} jam menyetir`, text)
}

function start() {
  if (timer) return
  timer = setInterval(check, 15000)
  if (onBreak.value) startFast() // istirahat yang sedang berjalan sebelum app dimuat ulang
  document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && check())
  check()
}
function stop() { clearInterval(timer); timer = null; stopFast() }
const dismiss = () => (alert.value = null)
async function askPermission() { try { return typeof Notification === 'undefined' ? 'unsupported' : await Notification.requestPermission() } catch { return 'denied' } }
const reset = () => { session.value = null; breaks.value = {}; notified.value = {}; alert.value = null; ['pod_drive_session', 'pod_drive_breaks', 'pod_drive_notified'].forEach((k) => localStorage.removeItem(k)) }

export function useDriveGuard() {
  return { LIMIT_H, REST_MIN, now, session, active, driveMs, hours, remainingMs, onBreak, breakMs, alert, sync, startBreak, endBreak, start, stop, check, dismiss, askPermission, reset }
}
