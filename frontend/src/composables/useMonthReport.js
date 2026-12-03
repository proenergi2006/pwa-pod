import { ref, computed } from 'vue'
import { listHistory } from '../api/pod'
import { selesaiAt, returnPending } from '../utils/status'

const wibDate = (iso) => new Date(iso).toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' }) // YYYY-MM-DD
const pad = (n) => String(n).padStart(2, '0')
const monthKey = (off) => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() + off); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}` }
const MAX_PAGES = 8

/**
 * Laporan pengiriman satu bulan dari riwayat (shipment yang SELESAI pada bulan itu, zona WIB).
 * Juga menurunkan: selesai hari ini & shipment yang P2H pulangnya belum diisi. Cache per bulan untuk tampilan offline.
 */
export function useMonthReport(getDriverId) {
  const offset = ref(0) // 0 = bulan ini, -1 = bulan lalu
  const items = ref([]), loading = ref(false), failed = ref(false), at = ref(0)
  const key = () => `pod_month_${getDriverId()}_${monthKey(offset.value)}`

  function hydrate() {
    try { const c = JSON.parse(localStorage.getItem(key()) || 'null'); if (c) { items.value = c.items; at.value = c.at } else { items.value = []; at.value = 0 } } catch { items.value = []; at.value = 0 }
  }
  async function load() {
    loading.value = true; failed.value = false
    const mk = monthKey(offset.value), mine = []
    try {
      for (let p = 1; p <= MAX_PAGES; p++) {
        const r = await listHistory({ per_page: 50, page: p })
        let older = false
        for (const s of r.data) {
          const d = selesaiAt(s) && wibDate(selesaiAt(s))
          if (d && d.slice(0, 7) === mk) mine.push(s)
          if (s.tanggal_loading && wibDate(s.tanggal_loading).slice(0, 7) < mk) older = true
        }
        if (older || r.meta.current_page >= r.meta.last_page) break
      }
      items.value = mine; at.value = Date.now()
      try { localStorage.setItem(key(), JSON.stringify({ items: mine.map(slim), at: at.value })) } catch { /* penyimpanan penuh */ }
    } catch { failed.value = true } finally { loading.value = false }
  }
  const setOffset = (o) => { offset.value = o; hydrate(); load() }

  const report = computed(() => {
    const list = items.value
    const vol = list.reduce((a, s) => a + (Number(s.realisasi_volume_liter ?? s.volume_muatan_liter) || 0), 0)
    const durs = list.map((s) => s.durasi_menit?.total).filter((n) => Number.isFinite(n))
    const late = list.filter((s) => s.sla?.terlambat_tiba === true).length, onTime = list.filter((s) => s.sla?.terlambat_tiba === false).length
    const [y, m] = monthKey(offset.value).split('-').map(Number), days = new Date(y, m, 0).getDate()
    const perDay = Array.from({ length: days }, () => 0)
    list.forEach((s) => { const d = Number(wibDate(selesaiAt(s)).slice(8, 10)); if (d >= 1 && d <= days) perDay[d - 1]++ })
    return {
      count: list.length, volume: vol, avgMin: durs.length ? Math.round(durs.reduce((a, b) => a + b, 0) / durs.length) : null,
      onTimePct: onTime + late ? Math.round((onTime / (onTime + late)) * 100) : null, perDay, days,
      label: new Date(y, m - 1, 1).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }),
    }
  })
  const doneToday = computed(() => (offset.value === 0 ? items.value.filter((s) => wibDate(selesaiAt(s)) === wibDate(new Date().toISOString())).length : 0))
  const pendingReturn = computed(() => items.value.filter(returnPending))
  return { offset, items, loading, failed, at, report, doneToday, pendingReturn, load, hydrate, setOffset }
}

// Simpan hanya yang dipakai (hemat localStorage): tanpa foto/jejak.
function slim(s) {
  return { id_dsd: s.id_dsd, nomor_do: s.nomor_do, customer: s.customer, status: s.status, tanggal_loading: s.tanggal_loading, progress: (s.progress || []).filter((p) => ['selesai', 'sampai_pool'].includes(p.status)),
    realisasi_volume_liter: s.realisasi_volume_liter, volume_muatan_liter: s.volume_muatan_liter, durasi_menit: s.durasi_menit, sla: s.sla ? { terlambat_tiba: s.sla.terlambat_tiba } : null, p2h_pulang: s.p2h_pulang ?? null }
}
