export const STAGES = ['open', 'mulai', 'tiba_terminal', 'mulai_loading', 'selesai_muat', 'tiba_customer', 'mulai_bongkar', 'selesai', 'sampai_pool']

// Delapan geser: Mulai -> Sampai lokasi loading -> Mulai loading -> Selesai loading -> Sampai lokasi customer
//                -> Mulai bongkar -> Selesai bongkar -> Sampai di pool.
export const STEP_LABEL = {
  mulai: 'Mulai',
  tiba_terminal: 'Sampai lokasi loading',
  mulai_loading: 'Mulai loading',
  selesai_muat: 'Selesai loading',
  tiba_customer: 'Sampai lokasi customer',
  mulai_bongkar: 'Mulai bongkar',
  selesai: 'Selesai bongkar',
  sampai_pool: 'Sampai di pool',
}

export function statusLabel(s) {
  switch (s) {
    case 'sampai_pool': return { text: 'Selesai', cls: 'done' }
    case 'selesai': return { text: 'Selesai bongkar', cls: 'done' }
    case 'open': return { text: 'Open', cls: 'open' }
    case 'mulai': return { text: 'Menuju lokasi loading', cls: 'prog' }
    case 'tiba_terminal': return { text: 'Di lokasi loading', cls: 'prog' }
    case 'mulai_loading': return { text: 'Sedang loading', cls: 'prog' }
    case 'selesai_muat': return { text: 'Menuju customer', cls: 'prog' }
    case 'tiba_customer': return { text: 'Di lokasi customer', cls: 'prog' }
    case 'mulai_bongkar': return { text: 'Sedang bongkar', cls: 'prog' }
    default: return { text: s, cls: '' }
  }
}

// Langkah berikutnya untuk shipment yang sedang berjalan (selaras dengan tombol geser di detail).
export const NEXT_STEP = {
  open: 'Mulai shipment',
  mulai: 'Sampai lokasi loading',
  tiba_terminal: 'Mulai loading',
  mulai_loading: 'Selesai loading',
  selesai_muat: 'Sampai lokasi customer',
  tiba_customer: 'Mulai bongkar',
  mulai_bongkar: 'Selesai bongkar',
  selesai: 'Sampai di pool',
}
export const isRunning = (s) => !!s && !['open', 'selesai', 'sampai_pool'].includes(s.status)
export const stepsDone = (s) => (s?.progress || []).filter((p) => p.tercapai).length

// P2H PULANG baru diwajibkan untuk shipment yang selesai SETELAH tanggal ini (hindari ratusan riwayat lama tampil "belum diisi").
export const P2H_PULANG_SINCE = import.meta.env.VITE_P2H_PULANG_SINCE || '2026-11-02'
export const selesaiAt = (s) => (s?.progress || []).find((p) => p.status === 'selesai')?.waktu || null
const wibDate = (iso) => new Date(iso).toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' })
/** Selesai bongkar pada/ setelah tanggal berlaku (hindari riwayat lama ikut diwajibkan). */
export const afterSince = (s) => { const at = selesaiAt(s); return !!at && wibDate(at) >= P2H_PULANG_SINCE }
/** Perjalanan pulang: sudah selesai bongkar tetapi belum geser "sampai di pool". */
export const returnDue = (s) => !!s && s.status === 'selesai' && afterSince(s)
/** Selesai bongkar, wajib P2H pulang, dan belum diisi. */
export const p2hPulangPending = (s) => !!s && ['selesai', 'sampai_pool'].includes(s.status) && !s.p2h_pulang && afterSince(s)
/** Ada yang belum beres di perjalanan pulang (P2H pulang atau sampai di pool). */
export const returnPending = (s) => returnDue(s) || p2hPulangPending(s)
