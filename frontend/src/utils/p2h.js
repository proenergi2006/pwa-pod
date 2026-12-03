import { submit } from '../offline/queue'
import { getPositionQuick } from './geo'
import TEMPLATES from '../data/p2hTemplates.json' // dihasilkan dari template Excel P2H: npm run p2h:templates

export const TIPE = TEMPLATES.map((t) => ({ id: t.id, label: t.label }))
export const template = (id) => TEMPLATES.find((t) => t.id === id) || null

export const emptyChecks = () => ({
  dokumen_lengkap: false, segel_sesuai: false, kendaraan_siap: false,
  tipe_template: null, odometer: '',
  detail: { items: {}, identifikasi: [false, false, false], catatan: '' },
  _legacy: false, // true = P2H lama (3 centang) yang sudah tersimpan di server, tanpa detail
})

/** Semua butir yang harus dijawab, rata (butir lampu bersarang ikut diratakan). */
export function flatItems(t) {
  if (!t) return []
  const out = []
  for (const sec of t.body) for (const it of sec.items) {
    if (it.sub?.length) it.sub.forEach((sb) => out.push({ ...sb, sec: sec.title, kel: false, group: it.label }))
    else out.push({ ...it, sec: sec.title, kel: false })
  }
  for (const sec of t.kelengkapan) for (const it of sec.items) out.push({ ...it, sec: sec.title, kel: true, aksi: 'Cek' })
  return out
}

/** Ringkasan kelengkapan pengisian + temuan. */
export function evaluate(c) {
  const t = template(c?.tipe_template)
  const all = flatItems(t), map = c?.detail?.items || {}
  const answered = all.filter((i) => map[i.code]?.s)
  const missing = all.filter((i) => !map[i.code]?.s)
  const needNote = all.filter((i) => ['x', 'o'].includes(map[i.code]?.s) && !String(map[i.code]?.c || '').trim())
  const hasX = all.some((i) => map[i.code]?.s === 'x')
  const hasO = all.some((i) => map[i.code]?.s === 'o')
  const odoOk = Number(c?.odometer) > 0 && (!c?._odoMin || Number(c.odometer) >= c._odoMin)
  const identOk = (c?.detail?.identifikasi || []).length === (t?.identifikasi.length || 0) && (c?.detail?.identifikasi || []).every(Boolean)
  const complete = !!t && !missing.length && !needNote.length && odoOk && identOk && !!c.segel_sesuai
  return { t, total: all.length, answered: answered.length, missing, needNote, hasX, hasO, odoOk, identOk, complete }
}

/** Isi tiga boolean lama dari hasil detail (Flutter/TMS & server masih membacanya). */
export function syncChecks(c) {
  const { t, missing, hasX } = evaluate(c)
  const map = c.detail.items
  const leg = t?.kelengkapan.find((s) => s.title === 'Legalitas')
  c.dokumen_lengkap = !!leg && leg.items.every((i) => ['ok', 'na'].includes(map[i.code]?.s))
  c.kendaraan_siap = !!t && !missing.length && !hasX
  return c
}

export const checksOk = (c) => !!(c && c.dokumen_lengkap && c.segel_sesuai && c.kendaraan_siap && (c._legacy || evaluate(c).complete))

/** Baca P2H tersimpan dari server menjadi bentuk `checks`. Tanpa detail = P2H lama (_legacy). */
export function fromSaved(saved) {
  const c = emptyChecks()
  c.dokumen_lengkap = !!saved.dokumen_lengkap; c.segel_sesuai = !!saved.segel_sesuai; c.kendaraan_siap = !!saved.kendaraan_siap
  if (saved.detail) { c.tipe_template = saved.tipe_template; c.odometer = saved.odometer ?? ''; c.detail = { items: {}, identifikasi: [false, false, false], catatan: '', ...saved.detail } }
  else c._legacy = true
  return c
}

/**
 * Kirim P2H: foto selfie dulu, lalu checklist (jenis 'berangkat' | 'pulang'). Lewat antrean offline, urutan terjaga.
 * Selfie opsional di sini hanya bila sudah pernah terunggah (blob null).
 */
export async function submitP2H(shipmentId, jenis, checks, selfieBlob) {
  if (selfieBlob) {
    const pos = await getPositionQuick()
    await submit('photo', shipmentId, { blob: selfieBlob, jenis_foto: jenis === 'pulang' ? 'selfie_pulang' : 'selfie_berangkat', latitude: pos?.latitude, longitude: pos?.longitude })
  }
  const { _legacy, _odoMin, tipe_template, odometer, detail, ...bools } = checks
  const body = { ...bools, jenis }
  if (!_legacy && tipe_template) Object.assign(body, { tipe_template, odometer: Number(odometer), detail: JSON.parse(JSON.stringify(detail)) })
  const r = await submit('pretrip', shipmentId, body)
  try { localStorage.removeItem(draftKey(shipmentId, jenis)) } catch { /* abaikan */ }
  return r
}

export const draftKey = (shipmentId, jenis) => `pod_p2h_draft:${shipmentId}:${jenis}`
