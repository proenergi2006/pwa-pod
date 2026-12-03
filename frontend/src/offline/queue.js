import { openDB } from 'idb'
import * as pod from '../api/pod'
import { isNetworkError, errorMessage } from '../api/client'

/**
 * Antrean aksi offline (IndexedDB). FIFO ketat per perangkat karena urutan
 * penting: milestone tracking harus berurutan, dan tanda tangan/realisasi
 * baru diterima server setelah 'tiba_customer' tercatat.
 *
 * Catatan: server mencatat recorded_at = waktu terima (now()), bukan waktu
 * aksi di lapangan. Aksi yang tertunda offline akan berstempel waktu sync.
 */
const DB = 'pod-queue'
const STORE = 'items'

const dbp = openDB(DB, 1, {
  upgrade(db) {
    db.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true })
  },
})

const handlers = {
  tracking: (i) => pod.postTracking(i.shipmentId, i.payload),
  pretrip: (i) => pod.postPretrip(i.shipmentId, i.payload),
  note: (i) => pod.postNote(i.shipmentId, i.payload.catatan),
  realization: (i) => pod.postRealization(i.shipmentId, i.payload),
  exception: (i) => pod.postException(i.shipmentId, i.payload),
  photo: (i) => pod.postPhoto(i.shipmentId, i.payload),
  signature: (i) => pod.postSignature(i.shipmentId, i.payload),
}

const listeners = new Set()
export const onQueueChange = (fn) => (listeners.add(fn), () => listeners.delete(fn))
const emit = async () => {
  const items = await listQueue()
  listeners.forEach((fn) => fn(items))
}

export async function listQueue() {
  return (await dbp).getAll(STORE)
}

export async function enqueue(kind, shipmentId, payload) {
  await (await dbp).add(STORE, { kind, shipmentId, payload, createdAt: Date.now(), error: null })
  await emit()
}

export async function discard(id) {
  await (await dbp).delete(STORE, id)
  await emit()
}

/**
 * Coba kirim langsung; bila gagal karena jaringan -> antrekan.
 * Error dari server (422/409/dll) dilempar ke pemanggil agar ditampilkan.
 * @returns {'sent'|'queued'}
 */
export async function submit(kind, shipmentId, payload) {
  // Jangan menyalip item yang sudah antre: jaga urutan.
  if ((await listQueue()).length) {
    await enqueue(kind, shipmentId, payload)
    flush()
    return 'queued'
  }
  try {
    await handlers[kind]({ shipmentId, payload })
    return 'sent'
  } catch (err) {
    if (isNetworkError(err)) {
      await enqueue(kind, shipmentId, payload)
      return 'queued'
    }
    throw err
  }
}

let flushing = false
export async function flush() {
  if (flushing || !navigator.onLine) return
  flushing = true
  try {
    const db = await dbp
    for (const item of await db.getAll(STORE)) {
      if (item.error) break // item macet ditolak server: butuh keputusan driver, jangan lanjut
      try {
        await handlers[item.kind](item)
        await db.delete(STORE, item.id)
      } catch (err) {
        if (isNetworkError(err)) break
        await db.put(STORE, { ...item, error: errorMessage(err) })
        break
      }
      await emit()
    }
  } finally {
    flushing = false
    await emit()
  }
}

export function startAutoFlush() {
  window.addEventListener('online', flush)
  document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && flush())
  setInterval(flush, 30000)
  flush()
}
