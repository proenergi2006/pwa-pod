<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { distanceMeters, fmtDistance, fmtDuration, rememberPosition } from '../utils/geo'
import { fetchRoute as requestRoute, TRUCK, ROUTING_PROVIDER } from '../utils/routing'
import Icon from './Icon.vue'

/**
 * Peta OpenStreetMap (Leaflet) + posisi driver langsung + rute TRUK (lihat utils/routing.js).
 * target: 'depot' | 'customer' — tujuan aktif.
 * Batasan PWA: posisi hanya diperbarui selama layar ini terbuka.
 *
 * Rute diminta ulang HANYA bila driver bergeser >150 m DAN sudah >15 dtk sejak permintaan terakhir, atau tujuan
 * berganti. Gagal/timeout -> garis lurus (sengaja BUKAN rute mobil, agar tidak menyesatkan truk).
 * Privasi: koordinat driver dikirim ke server routing; server demo publik tidak layak produksi.
 */
const REROUTE_METERS = 150, REROUTE_MIN_MS = 15000, TIMEOUT_MS = 8000

// pos / gpsState berasal dari useLiveLocation milik halaman (SATU pemantau GPS untuk peta & aturan radius; hemat baterai).
const props = defineProps({ depot: Object, customer: Object, target: String, radius: { type: Number, default: 200 }, pos: Object, gpsState: { type: String, default: 'wait' } })
const el = ref(null)
const gps = ref('wait') // wait | ok | denied | unavailable
const me = ref(null)
const follow = ref(false)
const route = ref(null) // { coords:[[lat,lng]], dist, dur }
const routeState = ref('idle') // idle | loading | ok | fail
const mapState = ref('loading') // loading | ready | error
const mapError = ref('')
let L, map, meMarker, accCircle, line, routeLine, routeCasing, radiusCircle, first = true, resizeObs
let lastReq = null, reqId = 0, ctrl = null, fitOnRoute = true, tileOk = 0, tileErr = 0, tileTimer = null

const active = computed(() => (props.target === 'customer' ? props.customer : props.depot) || null)
const activeLabel = computed(() => (props.target === 'customer' ? 'Customer' : 'Depot'))
const dist = computed(() => (me.value && active.value ? distanceMeters(me.value.lat, me.value.lng, active.value.lat, active.value.lng) : null))
const near = computed(() => dist.value !== null && dist.value <= (props.radius || 200)) // radius 0 (aturan mati): tetap tampilkan "Sudah dekat" di <=200 m sebagai info saja
const summary = computed(() => {
  if (near.value) return 'Sudah dekat'
  if (route.value) return `${fmtDistance(route.value.dist)} · ${fmtDuration(route.value.dur)}`
  return dist.value === null ? '' : fmtDistance(dist.value)
})
const badgeRoad = computed(() => (route.value?.mode === 'car' ? 'Rute mobil (bukan khusus truk)' : `Rute truk ${TRUCK.label}`))
const mode = computed(() => (route.value ? 'road' : routeState.value === 'loading' ? 'loading' : 'straight'))

const pin = (cls, label) => L.divIcon({ className: '', html: `<div class="pin ${cls}"><span>${label}</span></div>`, iconSize: [34, 42], iconAnchor: [17, 40] })
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])

function drawStatic() {
  const pts = []
  if (props.depot) { L.marker([props.depot.lat, props.depot.lng], { icon: pin('depot', 'D'), title: 'Depot' }).addTo(map).bindPopup(`<b>Depot</b><br>${esc(props.depot.nama)}`); pts.push([props.depot.lat, props.depot.lng]) }
  if (props.customer) { L.marker([props.customer.lat, props.customer.lng], { icon: pin('cust', 'C'), title: 'Customer' }).addTo(map).bindPopup(`<b>Customer</b><br>${esc(props.customer.nama)}`); pts.push([props.customer.lat, props.customer.lng]) }
  return pts
}

// Lingkaran radius tujuan aktif: area yang harus dimasuki driver untuk tahap sampai/selesai.
function drawRadius() {
  radiusCircle?.remove(); radiusCircle = null
  const a = active.value
  if (!map || !a || !props.radius) return
  radiusCircle = L.circle([a.lat, a.lng], { radius: props.radius, color: '#f08007', weight: 2, dashArray: '6 6', fillColor: '#f08007', fillOpacity: 0.1, interactive: false }).addTo(map)
}

function drawRoute() {
  routeLine?.remove(); routeCasing?.remove(); routeLine = routeCasing = null
  if (!route.value) return
  routeCasing = L.polyline(route.value.coords, { color: '#ffffff', weight: 9, opacity: 0.95, lineCap: 'round', lineJoin: 'round' }).addTo(map)
  routeLine = L.polyline(route.value.coords, { color: '#f08007', weight: 5, opacity: 1, lineCap: 'round', lineJoin: 'round' }).addTo(map)
  meMarker?.setZIndexOffset(1000)
}
// Garis lurus hanya sebagai cadangan selama belum ada rute jalan.
function refreshLine() {
  line?.remove(); line = null
  if (route.value || !me.value || !active.value) return
  line = L.polyline([[me.value.lat, me.value.lng], [active.value.lat, active.value.lng]], { color: '#f08007', weight: 4, opacity: 0.9, dashArray: '8 10' }).addTo(map)
}

async function fetchRoute(force = false) {
  const o = me.value, a = active.value
  if (!o || !a) return
  if (distanceMeters(o.lat, o.lng, a.lat, a.lng) < 50) return // sudah di lokasi
  const key = `${props.target}:${a.lat},${a.lng}`
  if (!force && lastReq && lastReq.key === key) {
    if (distanceMeters(lastReq.lat, lastReq.lng, o.lat, o.lng) < REROUTE_METERS) return
    if (Date.now() - lastReq.t < REROUTE_MIN_MS) return
  }
  lastReq = { key, lat: o.lat, lng: o.lng, t: Date.now() }
  ctrl?.abort()
  const my = ++reqId, c = (ctrl = new AbortController()), timer = setTimeout(() => c.abort(), TIMEOUT_MS)
  routeState.value = 'loading'
  try {
    const r = await requestRoute(o, a, c.signal)
    if (my !== reqId) return // sudah ada permintaan yang lebih baru
    route.value = r // { coords, dist, dur, mode: 'truck' | 'car' }
    routeState.value = 'ok'
    drawRoute(); refreshLine()
    if (fitOnRoute) { fitOnRoute = false; fit() }
  } catch {
    if (my !== reqId) return // dibatalkan oleh permintaan baru
    routeState.value = 'fail'
    lastReq.t = Date.now() // jangan menghujani server saat gagal; coba lagi setelah jeda
  } finally { clearTimeout(timer) }
}

function fit() {
  if (routeLine) { map.fitBounds(routeLine.getBounds(), { padding: [50, 50], maxZoom: 17 }); return }
  const pts = []
  if (me.value) pts.push([me.value.lat, me.value.lng])
  if (active.value) pts.push([active.value.lat, active.value.lng])
  if (pts.length > 1) map.fitBounds(pts, { padding: [50, 50], maxZoom: 17 })
  else if (pts.length === 1) map.setView(pts[0], 15)
}
function onPos(p) {
  gps.value = 'ok'
  me.value = { lat: p.coords.latitude, lng: p.coords.longitude, acc: p.coords.accuracy }
  rememberPosition({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy_m: p.coords.accuracy })
  const ll = [me.value.lat, me.value.lng]
  if (!meMarker) {
    meMarker = L.marker(ll, { icon: L.divIcon({ className: '', html: '<div class="me-dot"></div>', iconSize: [22, 22], iconAnchor: [11, 11] }), zIndexOffset: 1000, title: 'Posisi Anda' }).addTo(map)
    accCircle = L.circle(ll, { radius: me.value.acc, color: '#0a2c86', weight: 1, fillColor: '#04247a', fillOpacity: 0.12 }).addTo(map)
  } else { meMarker.setLatLng(ll); accCircle.setLatLng(ll).setRadius(me.value.acc) }
  refreshLine()
  fetchRoute()
  if (first) { first = false; fit() } else if (follow.value) map.panTo(ll)
}
// Posisi masuk dari props (bukan watchPosition sendiri).
const fromProps = (p) => onPos({ coords: { latitude: p.latitude, longitude: p.longitude, accuracy: p.accuracy_m || 0 } })
watch(() => props.pos, (p) => { if (p && map) fromProps(p) })
watch(() => props.gpsState, (s) => { if (!me.value && (s === 'denied' || s === 'unavailable')) gps.value = s })

async function init() {
  mapState.value = 'loading'; mapError.value = ''; tileOk = tileErr = 0
  try {
    L = (await import('leaflet')).default
    await import('leaflet/dist/leaflet.css')
    map?.remove(); meMarker = accCircle = line = routeLine = routeCasing = null; first = true
    map = L.map(el.value, { zoomControl: false, attributionControl: true }).setView([-6.2, 106.82], 12)
    const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map)
    tiles.on('tileload', () => { tileOk++; mapState.value = 'ready' })
    tiles.on('tileerror', () => { tileErr++ })
    // Tidak ada satu tile pun yang termuat dalam 10 dtk -> kemungkinan internet/DNS/pemblokiran, beri tahu pengguna.
    clearTimeout(tileTimer)
    tileTimer = setTimeout(() => { if (!tileOk) { mapState.value = 'error'; mapError.value = 'Gambar peta tidak bisa diunduh. Periksa sinyal/data internet, atau coba jaringan lain.' } }, 10000)
    const pts = drawStatic()
  drawRadius()
    if (pts.length > 1) map.fitBounds(pts, { padding: [40, 40] }); else if (pts.length === 1) map.setView(pts[0], 14)
    resizeObs?.disconnect(); resizeObs = new ResizeObserver(() => map.invalidateSize()); resizeObs.observe(el.value)
    if (props.pos) fromProps(props.pos)
    else if (props.gpsState === 'denied' || props.gpsState === 'unavailable') gps.value = props.gpsState
  } catch (e) {
    mapState.value = 'error'; mapError.value = 'Komponen peta gagal dimuat. Muat ulang aplikasi (tarik refresh) lalu coba lagi.'
  }
}
onMounted(init)
onBeforeUnmount(() => { clearTimeout(tileTimer); ctrl?.abort(); resizeObs?.disconnect(); map?.remove() })
watch(() => props.target, () => {
  // Tujuan berganti: rute lama tidak berlaku lagi.
  ++reqId; ctrl?.abort(); route.value = null; routeState.value = 'idle'; lastReq = null; fitOnRoute = true
  drawRoute(); refreshLine(); drawRadius(); if (me.value) { fit(); fetchRoute(true) }
})
</script>

<template>
  <div class="map-wrap" :data-route="mode">
    <div ref="el" class="map" />
    <div v-if="mapState !== 'ready'" class="map-overlay">
      <template v-if="mapState === 'loading'"><span class="spin" />Memuat peta…</template>
      <template v-else><Icon name="alert" :size="26" /><p>{{ mapError }}</p><button class="btn sm orange" @click="init">Coba lagi</button></template>
    </div>
    <div class="map-info" :class="{ near }">
      <template v-if="!active"><Icon name="alert" :size="18" />Koordinat {{ activeLabel.toLowerCase() }} belum tersedia.</template>
      <template v-else-if="gps === 'ok'"><Icon name="pin" :size="18" /><span>Menuju <b>{{ activeLabel }}</b>: {{ active.nama }}</span><strong class="d">{{ summary }}</strong></template>
      <template v-else-if="gps === 'denied'"><Icon name="alert" :size="18" />Izin lokasi ditolak. Aktifkan lokasi untuk situs ini.</template>
      <template v-else-if="gps === 'unavailable'"><Icon name="alert" :size="18" />GPS tidak tersedia.</template>
      <template v-else><Icon name="navigate" :size="18" />Mencari posisi GPS…</template>
    </div>
    <div v-if="gps === 'ok' && active" class="map-badge" :class="mode">
      {{ mode === 'road' ? badgeRoad : mode === 'loading' ? 'Mencari rute truk…' : 'Garis lurus (rute truk tidak tersedia)' }}
    </div>
    <div class="map-tools">
      <button class="iconbtn" :class="{ on: follow }" aria-label="Ikuti posisi saya" @click="follow = !follow; follow && me && map.panTo([me.lat, me.lng])"><Icon name="navigate" :size="20" /></button>
      <button class="iconbtn" aria-label="Tampilkan semua" @click="fit"><Icon name="pin" :size="20" /></button>
    </div>
  </div>
</template>
