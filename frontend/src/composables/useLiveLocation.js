import { ref, onMounted, onBeforeUnmount } from 'vue'
import { rememberPosition, kmh } from '../utils/geo'

/** Posisi langsung (foreground) untuk memeriksa radius lokasi. `at` = waktu fix terakhir (ms). */
export function useLiveLocation() {
  const pos = ref(null), state = ref('wait'), at = ref(0)
  let watchId = null, timer = null
  const apply = (p) => {
    const v = { latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy_m: p.coords.accuracy, ...kmh(p.coords.speed) }
    pos.value = v; at.value = Date.now(); state.value = 'ok'; rememberPosition(v)
  }
  const fail = (e) => { if (e.code === 1) state.value = 'denied'; else if (!pos.value) state.value = 'unavailable' }
  onMounted(() => {
    if (!navigator.geolocation) { state.value = 'unavailable'; return }
    watchId = navigator.geolocation.watchPosition(apply, fail, { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 })
    // watchPosition hanya memanggil saat posisi BERUBAH; segarkan berkala agar HP yang sedang diam tidak dianggap basi.
    timer = setInterval(() => navigator.geolocation.getCurrentPosition(apply, () => {}, { enableHighAccuracy: true, maximumAge: 10000, timeout: 8000 }), 12000)
  })
  onBeforeUnmount(() => { if (watchId != null) navigator.geolocation?.clearWatch(watchId); clearInterval(timer) })
  return { pos, state, at }
}
