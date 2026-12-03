/**
 * Routing untuk truk (Fuso / tronton), BUKAN rute mobil biasa.
 *
 * Penyedia (VITE_ROUTING_PROVIDER):
 *  - 'valhalla-truck' (default): Valhalla dengan costing "truck" + dimensi/berat kendaraan + hazmat (BBM).
 *  - 'osrm': OSRM profil mobil — hanya cadangan; hasilnya dilabeli "rute mobil".
 *
 * PERINGATAN: server demo publik (valhalla1.openstreetmap.de / router.project-osrm.org) tanpa jaminan layanan dan
 * koordinat driver dikirim ke pihak ketiga. Produksi: pasang Valhalla sendiri (VITE_VALHALLA_URL).
 * Batasan data: pembatasan kelas jalan / tonase di Indonesia sering TIDAK tercatat di OSM, jadi rute truk ini
 * BELUM menjamin patuh kelas jalan. Lihat catatan di dokumentasi.
 */
const PROVIDER = import.meta.env.VITE_ROUTING_PROVIDER || 'valhalla-truck'
const VALHALLA = (import.meta.env.VITE_VALHALLA_URL || 'https://valhalla1.openstreetmap.de').replace(/\/$/, '')
const OSRM = (import.meta.env.VITE_OSRM_URL || 'https://router.project-osrm.org').replace(/\/$/, '')
const TIMEOUT_MS = 8000

// Preset kendaraan (meter / ton). Ganti lewat VITE_TRUCK_CLASS atau tiap angka VITE_TRUCK_*.
const PRESETS = {
  tronton: { label: 'tronton', weight: 26, axle_load: 10, height: 4.0, width: 2.5, length: 12 },
  fuso: { label: 'Fuso', weight: 14, axle_load: 8, height: 3.5, width: 2.4, length: 8.5 },
}
const num = (v, d) => (v !== undefined && v !== '' && Number.isFinite(Number(v)) ? Number(v) : d)
const cls = PRESETS[import.meta.env.VITE_TRUCK_CLASS] || PRESETS.tronton
export const TRUCK = {
  label: cls.label,
  weight: num(import.meta.env.VITE_TRUCK_WEIGHT_T, cls.weight),
  axle_load: num(import.meta.env.VITE_TRUCK_AXLE_T, cls.axle_load),
  height: num(import.meta.env.VITE_TRUCK_HEIGHT_M, cls.height),
  width: num(import.meta.env.VITE_TRUCK_WIDTH_M, cls.width),
  length: num(import.meta.env.VITE_TRUCK_LENGTH_M, cls.length),
  hazmat: import.meta.env.VITE_TRUCK_HAZMAT !== 'false', // muatan BBM = bahan berbahaya
}
export const ROUTING_PROVIDER = PROVIDER

/** Dekode polyline Google/Valhalla (presisi 6 untuk Valhalla). -> [[lat,lng],...] */
export function decodePolyline(str, precision = 6) {
  const f = 10 ** precision, out = []
  let i = 0, lat = 0, lng = 0
  while (i < str.length) {
    for (const axis of [0, 1]) {
      let shift = 0, result = 0, b
      do { b = str.charCodeAt(i++) - 63; result |= (b & 0x1f) << shift; shift += 5 } while (b >= 0x20)
      const d = result & 1 ? ~(result >> 1) : result >> 1
      if (axis === 0) lat += d; else lng += d
    }
    out.push([lat / f, lng / f])
  }
  return out
}

async function valhallaTruck(from, to, signal) {
  const body = {
    locations: [{ lat: from.lat, lon: from.lng }, { lat: to.lat, lon: to.lng }],
    costing: 'truck',
    costing_options: { truck: { weight: TRUCK.weight, axle_load: TRUCK.axle_load, height: TRUCK.height, width: TRUCK.width, length: TRUCK.length, hazmat: TRUCK.hazmat } },
    directions_options: { units: 'kilometers' },
    directions_type: 'none', // hanya geometri + ringkasan (hemat data)
  }
  const res = await fetch(`${VALHALLA}/route`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), signal })
  if (!res.ok) throw new Error(`Valhalla ${res.status}`)
  const j = await res.json()
  const leg = j.trip?.legs?.[0]
  if (!leg?.shape) throw new Error('Valhalla: tidak ada rute')
  return { coords: decodePolyline(leg.shape, 6), dist: j.trip.summary.length * 1000, dur: j.trip.summary.time, mode: 'truck' }
}

async function osrmCar(from, to, signal) {
  const res = await fetch(`${OSRM}/route/v1/driving/${from.lng},${from.lat};${to.lng},${to.lat}?overview=full&geometries=geojson&steps=false`, { signal })
  if (!res.ok) throw new Error(`OSRM ${res.status}`)
  const j = await res.json(), r = j.routes?.[0]
  if (j.code !== 'Ok' || !r) throw new Error(j.code || 'no route')
  return { coords: r.geometry.coordinates.map(([x, y]) => [y, x]), dist: r.distance, dur: r.duration, mode: 'car' }
}

/** @returns {Promise<{coords:[number,number][], dist:number, dur:number, mode:'truck'|'car'}>} — melempar bila gagal */
export function fetchRoute(from, to, signal) {
  return PROVIDER === 'osrm' ? osrmCar(from, to, signal) : valhallaTruck(from, to, signal)
}
