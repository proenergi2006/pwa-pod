const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']

/** 'YYYY-MM-DD' (atau ISO) -> Date lokal pada tanggal itu (tanpa geseran zona waktu). */
export function parseDateOnly(v) {
  if (!v) return null
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v))
  if (!m) { const d = new Date(v); return isNaN(d) ? null : d }
  return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))
}
export function fmtDate(v) {
  const d = parseDateOnly(v)
  return d ? `${d.getDate()} ${BULAN[d.getMonth()]} ${d.getFullYear()}` : '-'
}
/** Selisih hari kalender dari hari ini (negatif = sudah lewat). */
export function daysUntil(v) {
  const d = parseDateOnly(v)
  if (!d) return null
  const t = new Date(); t.setHours(0, 0, 0, 0)
  return Math.round((d - t) / 86400000)
}
export function agoLabel(ms, now = Date.now()) {
  if (!ms) return ''
  const s = Math.max(0, Math.round((now - ms) / 1000))
  if (s < 10) return 'baru saja'
  if (s < 60) return `${s} dtk lalu`
  const m = Math.round(s / 60)
  return m < 60 ? `${m} mnt lalu` : `${Math.round(m / 60)} jam lalu`
}
