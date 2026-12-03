<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { listShipments } from '../api/pod'
import { useMonthReport } from '../composables/useMonthReport'
import MonthReportCard from '../components/MonthReportCard.vue'
import { errorMessage } from '../api/client'
import { useAuth } from '../stores/auth'
import { useNotif } from '../stores/notif'
import { submit } from '../offline/queue'
import { getPosition, assetUrl } from '../utils/geo'
import { submitP2H } from '../utils/p2h'
import { isRunning } from '../utils/status'
import { agoLabel } from '../utils/time'
import { usePullToRefresh } from '../composables/usePullToRefresh'
import ShipmentCard from '../components/ShipmentCard.vue'
import ResumeCard from '../components/ResumeCard.vue'
import ReadinessCard from '../components/ReadinessCard.vue'
import StartSheet from '../components/StartSheet.vue'
import RestCard from '../components/RestCard.vue'
import { useDriveGuard } from '../composables/useDriveGuard'
import { useTracker } from '../stores/tracker'
import Icon from '../components/Icon.vue'
import CountUp from '../components/CountUp.vue'

const AUTO_MS = 30000, MAX_PAGES = 5, DONE_EVERY = 10 // "selesai hari ini" tiap ~5 menit (berat: memuat riwayat)
const CACHE_KEY = 'pod_home_cache'
const auth = useAuth(), notif = useNotif(), router = useRouter()
const todayWib = () => new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' })

// Data terakhir disimpan agar Beranda langsung tampil (termasuk saat dibuka tanpa sinyal), lalu diperbarui senyap.
function readCache() {
  try {
    const c = JSON.parse(localStorage.getItem(CACHE_KEY) || 'null')
    return c && c.driverId === auth.driver?.id && Array.isArray(c.items) ? c : null
  } catch { return null }
}
function writeCache() {
  try { localStorage.setItem(CACHE_KEY, JSON.stringify({ driverId: auth.driver?.id, items: items.value, total: total.value, page: page.value, last: last.value, at: updatedAt.value })) } catch { /* penyimpanan penuh/diblokir: abaikan */ }
}
const cached = readCache()
const drive = useDriveGuard()
const tracker = useTracker()
const month = useMonthReport(() => auth.driver?.id)
month.hydrate()

const items = ref(cached?.items || []), loading = ref(!cached), refreshing = ref(false), error = ref('')
const page = ref(cached?.page || 1), last = ref(cached?.last || 1), total = ref(cached?.total || 0)
const updatedAt = ref(cached?.at || 0), failed = ref(false), now = ref(Date.now()), tick = ref(0)
const freshIds = ref(new Set()), toast = ref(''), ringing = ref(false)
const startTarget = ref(null), startBusy = ref(false), startErr = ref('')
let seq = 0, timer = null, clock = null, toastTimer = null, cycles = 0

const initial = computed(() => (auth.driver?.nama || '?').trim().charAt(0).toUpperCase())
const running = computed(() => items.value.filter(isRunning))
const resume = computed(() => running.value[0] || null)
const rest = computed(() => items.value.filter((s) => s.id_dsd !== resume.value?.id_dsd))
const blockReason = computed(() => (resume.value ? `Selesaikan ${resume.value.nomor_do} dulu` : ''))
const updatedLabel = computed(() => agoLabel(updatedAt.value, now.value))
const greet = () => { const h = new Date().getHours(); return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 19 ? 'Selamat sore' : 'Selamat malam' }

function showToast(msg) {
  toast.value = msg; navigator.vibrate?.([30, 40, 30])
  clearTimeout(toastTimer); toastTimer = setTimeout(() => (toast.value = ''), 4200)
}

/** Muat halaman 1..n. Perbarui senyap (tanpa kerangka loading) agar daftar tidak berkedip. */
async function load({ silent = false } = {}) {
  const my = ++seq
  if (!silent) loading.value = true
  refreshing.value = true; error.value = ''
  try {
    const want = silent ? Math.min(page.value, MAX_PAGES) : 1 // jaga halaman yang sudah dibuka pengguna
    let data = [], meta = null
    for (let p = 1; p <= want; p++) {
      const r = await listShipments({ status: 'open', page: p })
      data = data.concat(r.data); meta = r.meta
      if (r.meta.current_page >= r.meta.last_page) break
    }
    if (my !== seq) return // ada pemuatan yang lebih baru
    const first = updatedAt.value === 0
    const before = new Set(items.value.map((s) => s.id_dsd))
    const added = first ? [] : data.filter((s) => !before.has(s.id_dsd))
    items.value = data
    page.value = meta.current_page; last.value = meta.last_page; total.value = meta.total
    updatedAt.value = Date.now(); failed.value = false
    writeCache()
    if (added.length) {
      freshIds.value = new Set(added.map((s) => s.id_dsd))
      setTimeout(() => (freshIds.value = new Set()), 6000)
      showToast(added.length === 1 ? '1 shipment baru masuk' : `${added.length} shipment baru masuk`)
    }
  } catch (e) {
    if (my !== seq) return
    if (!items.value.length) error.value = errorMessage(e) // data lama tetap ditampilkan bila ada
    failed.value = true
  } finally { if (my === seq) { loading.value = false; refreshing.value = false } }
}

async function loadMore() {
  loading.value = true
  try {
    const r = await listShipments({ status: 'open', page: page.value + 1 })
    items.value = items.value.concat(r.data)
    page.value = r.meta.current_page; last.value = r.meta.last_page; total.value = r.meta.total
  } catch (e) { error.value = errorMessage(e) } finally { loading.value = false }
}

const manualRefresh = async () => { tick.value++; notif.refreshCount(); month.load(); await load({ silent: true }) }
const { pull, refreshing: ptrBusy, armed } = usePullToRefresh(manualRefresh)

const autoRefresh = () => {
  if (document.visibilityState !== 'visible' || !navigator.onLine) return
  load({ silent: true }); notif.refreshCount()
  if (++cycles % DONE_EVERY === 0) month.load()
}
const onVisible = () => { if (document.visibilityState === 'visible' && Date.now() - updatedAt.value > 5000) autoRefresh() }

// Lonceng berayun + getar saat ada notifikasi baru.
// Sinkronkan penghitung menyetir dari shipment berjalan (atau yang masih menunggu P2H pulang).
watch([resume, () => month.pendingReturn.value], ([r, pend]) => {
  if (r) drive.sync(r); else if (pend[0]) drive.sync(pend[0])
  // Pelacakan lokasi tetap berjalan walau driver berada di Beranda (bukan hanya di layar detail shipment).
  const active = r || pend[0]
  if (active) tracker.start(active.id_dsd)
}, { immediate: true })
watch(() => notif.unread, (n, o) => {
  if (n > o) { ringing.value = true; navigator.vibrate?.([60, 40, 60]); setTimeout(() => (ringing.value = false), 1300) }
})

function askStart(s) { startErr.value = ''; startTarget.value = s }
async function doStart({ checks, selfie }) {
  const s = startTarget.value
  if (!s) return
  startBusy.value = true; startErr.value = ''
  try {
    const pos = await getPosition()
    if (!pos) throw new Error('GPS')
    await submitP2H(s.id_dsd, 'berangkat', checks, selfie) // selfie + P2H; updateOrCreate di server: aman diulang
    const r = await submit('tracking', s.id_dsd, { status: 'mulai', ...pos })
    startTarget.value = null
    if (r === 'queued') {
      items.value = items.value.map((x) => (x.id_dsd === s.id_dsd ? { ...x, status: 'mulai' } : x)); writeCache()
      showToast('Offline: shipment dimulai, terkirim otomatis saat ada sinyal')
    }
    router.push({ name: 'shipment', params: { id: s.id_dsd } })
  } catch (e) {
    startErr.value = e.message === 'GPS' ? 'Lokasi tidak tersedia. Aktifkan GPS dan izinkan lokasi untuk situs ini.' : errorMessage(e)
  } finally { startBusy.value = false }
}

onMounted(() => {
  load({ silent: !!cached }); month.load(); notif.refreshCount()
  timer = setInterval(autoRefresh, AUTO_MS)
  clock = setInterval(() => (now.value = Date.now()), 15000)
  document.addEventListener('visibilitychange', onVisible)
  window.addEventListener('online', autoRefresh)
})
onBeforeUnmount(() => {
  clearInterval(timer); clearInterval(clock); clearTimeout(toastTimer)
  document.removeEventListener('visibilitychange', onVisible); window.removeEventListener('online', autoRefresh)
})
const faceHide = ref(localStorage.getItem('pod_face_promo_hide') === '1')
function hideFace() { faceHide.value = true; try { localStorage.setItem('pod_face_promo_hide', '1') } catch { /* abaikan */ } }
async function logout() {
  if (!confirm('Keluar dari aplikasi?')) return
  await auth.logout(); router.replace({ name: 'login' })
}
</script>

<template>
  <div class="ptr" :class="{ armed, spin: ptrBusy || (refreshing && pull > 0) }"
    :style="{ opacity: Math.min(1, pull / 40), transform: `translate(-50%, ${pull - 54}px)`, transition: pull > 0 && !ptrBusy ? 'none' : 'transform .3s, opacity .3s' }">
    <Icon name="refresh" :size="22" :style="{ transform: `rotate(${pull * 4}deg)` }" />
  </div>

  <div class="hero">
    <div class="row">
      <div class="row" style="justify-content:flex-start;gap:10px;flex:1;min-width:0">
        <img class="brand" src="/icons/logo.png" alt="Orca X" width="38" height="38" />
        <div style="min-width:0"><div class="hello">{{ greet() }},</div><strong class="hname">{{ auth.driver?.nama }}</strong></div>
      </div>
      <div class="row" style="gap:6px;flex:none">
        <router-link to="/notifications" class="iconbtn bellbtn" :class="{ ring: ringing }" :aria-label="notif.unread ? `Notifikasi, ${notif.unread} belum dibaca` : 'Notifikasi'">
          <Icon name="bell" />
          <span v-if="notif.unread" class="nb">{{ notif.unread > 9 ? '9+' : notif.unread }}</span>
        </router-link>
        <button class="iconbtn" aria-label="Keluar" data-test="home-logout" @click="logout"><Icon name="logout" /></button>
        <button class="iconbtn" aria-label="Muat ulang" @click="manualRefresh"><Icon name="refresh" :class="{ spinning: refreshing }" /></button>
        <div class="avatar hav"><img v-if="auth.driver?.foto_url" :src="assetUrl(auth.driver.foto_url)" alt="" /><template v-else>{{ initial }}</template></div>
      </div>
    </div>
  </div>
  <div class="stats">
    <div class="stat accent"><b><CountUp :value="total" /></b><span>Task aktif</span></div>
    <router-link v-if="resume" class="stat link" :to="{ name: 'shipment', params: { id: resume.id_dsd } }">
      <b><CountUp :value="running.length" /></b><span>Berjalan</span><Icon name="chevrons" :size="16" class="go" />
    </router-link>
    <div v-else class="stat"><b><CountUp :value="0" /></b><span>Berjalan</span></div>
    <router-link class="stat done" to="/history"><b><CountUp :value="month.doneToday.value" /></b><span>Selesai hari ini</span></router-link>
  </div>

  <RestCard compact />
  <router-link v-if="auth.driver && auth.driver.face_enrolled === false && !faceHide" to="/profile" class="card" data-test="face-promo" style="display:flex;align-items:center;gap:10px;margin:0 16px 12px;text-decoration:none;color:inherit">
    <Icon name="user" :size="22" /><span style="flex:1;font-size:14px"><b>Masuk lebih cepat dengan wajah.</b> Daftarkan wajah Anda di Profil.</span>
    <button type="button" class="btn ghost sm" aria-label="Tutup" @click.prevent="hideFace">Nanti</button>
  </router-link>
  <ReadinessCard :tick="tick" compact :driver="auth.driver?.nama" />

  <router-link v-for="s in month.pendingReturn.value" :key="s.id_dsd" class="p2h-alert" :to="{ name: 'shipment', params: { id: s.id_dsd } }">
    <Icon name="alert" :size="22" /><span><b>{{ s.p2h_pulang ? 'Belum sampai di pool' : 'P2H pulang belum diisi' }}</b><small>{{ s.nomor_do }} · {{ s.p2h_pulang ? 'geser "sampai di pool" saat tiba' : 'isi P2H + selfie sebelum pulang' }}</small></span><Icon name="chevrons" :size="16" />
  </router-link>
  <ResumeCard v-if="resume" :s="resume" />

  <p v-if="error" class="err" style="margin:0 16px 14px">{{ error }}</p>
  <template v-if="loading && !items.length"><div class="skel" /><div class="skel" /></template>
  <div v-if="!loading && !items.length && !error" class="empty">
    <div class="ic"><Icon name="truck" :size="34" /></div>
    <strong style="color:var(--navy)">Belum ada shipment</strong>
    <p class="muted">Tugas dari Logistik akan muncul di sini otomatis.</p>
  </div>

  <div v-if="items.length" class="sec">
    <h2>{{ !resume ? 'Daftar shipment' : rest.length ? 'Shipment berikutnya' : 'Tidak ada shipment lain' }}</h2>
    <span class="upd" :class="{ bad: failed }"><i class="d" />{{ failed ? 'Gagal memperbarui' : 'Diperbarui' }} {{ updatedLabel }}</span>
  </div>
  <ShipmentCard v-for="(s, i) in rest" :key="s.id_dsd" :s="s" :i="i" :fresh="freshIds.has(s.id_dsd)" :block="blockReason" @start="askStart" />
  <div v-if="page < last" style="padding:0 16px"><button class="btn ghost" :disabled="loading" @click="loadMore">Muat lebih banyak</button></div>

  <MonthReportCard :r="month.report.value" :offset="month.offset.value" :loading="month.loading.value" :failed="month.failed.value" :at="month.at.value" @offset="month.setOffset" />

  <StartSheet v-if="startTarget" :s="startTarget" :busy="startBusy" :error="startErr" @confirm="doStart" @cancel="startTarget = null" />
  <transition name="toast"><div v-if="toast" class="toast" role="status"><Icon name="truck" :size="20" />{{ toast }}</div></transition>
</template>
