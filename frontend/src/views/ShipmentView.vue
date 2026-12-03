<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { getShipment, listShipments } from '../api/pod'
import { useTracker } from '../stores/tracker'
import { submit } from '../offline/queue'
import { errorMessage } from '../api/client'
import { getPosition, mapsDirectionsUrl, fmtWib, assetUrl, toPoint, evalGeofence, fmtDistance, GEOFENCE_M, GEOFENCE_ON } from '../utils/geo'
import { useLiveLocation } from '../composables/useLiveLocation'
import { statusLabel, isRunning, p2hPulangPending, returnDue, STEP_LABEL } from '../utils/status'
import { emptyChecks, checksOk, submitP2H, fromSaved } from '../utils/p2h'
import P2hPanel from '../components/P2hPanel.vue'
import RestCard from '../components/RestCard.vue'
import { useDriveGuard } from '../composables/useDriveGuard'
import Icon from '../components/Icon.vue'
import MapPanel from '../components/MapPanel.vue'
import Confetti from '../components/Confetti.vue'
import SlideConfirm from '../components/SlideConfirm.vue'
import PhotoSection from '../components/PhotoSection.vue'
import SignaturePanel from '../components/SignaturePanel.vue'

const props = defineProps({ id: String })
const drive = useDriveGuard()
const router = useRouter()
const s = ref(null), loading = ref(true), error = ref(''), busy = ref(false), info = ref('')

// Form lokal
// P2H berangkat (sebelum mulai): daftar periksa lengkap + selfie. P2H pulang (setelah selesai bongkar): sama, diisi lagi.
const p2h = ref(emptyChecks()), selfieB = ref(null)
const p2hPulang = ref(emptyChecks()), selfiePulang = ref(null), sendingPulang = ref(false)
const catatan = ref('')
let checklistLoaded = false
const volume = ref('')
const exc = ref({ jenis: 'partial', catatan: '', volume_realisasi: '' })
const showExc = ref(false)

const status = computed(() => s.value?.status ?? 'open')
const otherRunning = ref(null) // shipment lain yang sedang berjalan (aturan PRD: satu shipment aktif per driver)
const photos = (jenis) => (s.value?.foto || []).filter((p) => p.jenis_foto === jenis)
const done = computed(() => ['selesai', 'sampai_pool'].includes(status.value)) // selesai bongkar (formulir bukti dikunci)
const atPool = computed(() => status.value === 'sampai_pool')
// Perjalanan pulang: selesai bongkar tapi belum geser "sampai di pool" (wajib P2H pulang dulu).
const returnLeg = computed(() => returnDue(s.value))
// Tujuan aktif di peta: sebelum selesai muat -> depot; sesudahnya -> customer.
const depotPt = computed(() => toPoint(s.value?.lokasi_muat))
const custPt = computed(() => toPoint(s.value?.lokasi_bongkar))
const mapTarget = computed(() => (['selesai_muat', 'tiba_customer', 'mulai_bongkar'].includes(status.value) ? 'customer' : 'depot'))
const showMap = computed(() => !!s.value && !done.value && (depotPt.value || custPt.value))

// Tahap berikutnya: status yang dikirim ke /tracking + syarat bukti.
const NEXT = {
  // Delapan geser: mulai -> sampai lokasi loading -> mulai loading -> selesai loading -> sampai lokasi customer
  //                -> mulai bongkar -> selesai bongkar -> sampai di pool.
  open: { to: 'mulai', label: 'Geser untuk mulai shipment' },
  mulai: { to: 'tiba_terminal', label: 'Geser: sampai lokasi loading' },
  tiba_terminal: { to: 'mulai_loading', label: 'Geser: mulai loading' },
  mulai_loading: { to: 'selesai_muat', label: 'Geser: selesai loading' },
  selesai_muat: { to: 'tiba_customer', label: 'Geser: sampai lokasi customer' },
  tiba_customer: { to: 'mulai_bongkar', label: 'Geser: mulai bongkar' },
  mulai_bongkar: { to: 'selesai', label: 'Geser: selesai bongkar' },
  selesai: { to: 'sampai_pool', label: 'Geser: sampai di pool' },
}
// 'selesai' hanya punya geser lanjutan (sampai di pool) bila masih perjalanan pulang; riwayat lama dianggap selesai.
const next = computed(() => (status.value === 'selesai' && !returnLeg.value ? null : NEXT[status.value]))
const badge = computed(() => (returnLeg.value ? { text: 'Perjalanan pulang', cls: 'prog' } : statusLabel(status.value)))

// ---- Aturan revisi -------------------------------------------------------------------------
// 1) Mulai shipment: dokumen lengkap, segel sesuai, kendaraan siap WAJIB dicentang.
// 2) Sampai & selesai MUAT: harus di dalam radius DEPOT. Sampai & selesai BONGKAR: di dalam radius lokasi bongkar.
const live = useLiveLocation()
const nowTick = ref(Date.now()); let tickTimer = null
const livePos = computed(() => (nowTick.value - live.at.value < 90000 ? live.pos.value : null)) // fix >90 dtk dianggap basi
const checklistOk = computed(() => checksOk(p2h.value))
const selfieOk = computed(() => !!selfieB.value || photos('selfie_berangkat').length > 0)
// status berjalan -> lokasi yang harus dimasuki untuk tahap berikutnya
const geoTarget = computed(() => {
  if (!GEOFENCE_ON) return null // aturan radius dimatikan: tidak ada tujuan geofence -> tidak ada pemeriksaan, keterangan, maupun penguncian
  if (['mulai', 'tiba_terminal', 'mulai_loading'].includes(status.value)) return { label: 'depot', pt: depotPt.value }
  if (['selesai_muat', 'tiba_customer'].includes(status.value)) return { label: 'lokasi customer', pt: custPt.value }
  return null
})
const geo = computed(() => {
  const t = geoTarget.value
  if (!t) return null
  if (live.state.value === 'denied' || (live.state.value === 'unavailable' && t.pt)) return { ...t, state: 'denied' }
  return { ...t, ...evalGeofence(livePos.value, t.pt) }
})
// 'no-target' (koordinat belum ada di data) sengaja TIDAK memblokir: driver tidak boleh macet karena data master kosong.
const geoBlocks = computed(() => !!geo.value && geo.value.state !== 'inside' && geo.value.state !== 'no-target')
const geoText = computed(() => {
  const g = geo.value
  if (!g) return ''
  // Sengaja ringkas (satu baris): bilah aksi menempel di layar, jangan menutupi formulir di bawahnya.
  switch (g.state) {
    case 'inside': return `Di area ${g.label} (${fmtDistance(g.dist)})`
    case 'outside': return `${fmtDistance(g.dist)} dari ${g.label} · masuk radius ${GEOFENCE_M} m`
    case 'weak': return `Akurasi GPS ±${Math.round(g.acc)} m · pindah ke area terbuka`
    case 'denied': return 'Aktifkan izin lokasi untuk melanjutkan'
    case 'no-target': return `Koordinat ${g.label} belum ada · radius tidak diperiksa`
    default: return 'Menunggu posisi GPS…'
  }
})

// Syarat sebelum tombol geser aktif (selaras PRD FR-6/FR-10/FR-13).
const blocker = computed(() => {
  if (!s.value) return ''
  if (status.value === 'open' && otherRunning.value) return `Selesaikan ${otherRunning.value.nomor_do} yang sedang berjalan dulu.`
  if (status.value === 'open' && !checklistOk.value) return 'Lengkapi daftar periksa P2H (tanpa butir X, segel sesuai) untuk memulai.'
  if (status.value === 'open' && !selfieOk.value) return 'Ambil selfie P2H berangkat untuk memulai.'
  // Selesai loading: dokumen, segel, dan sampel WAJIB difoto (diisi setelah "mulai loading").
  if (status.value === 'mulai_loading') {
    if (!photos('surat_jalan').length) return 'Ambil foto dokumen (surat jalan).'
    if (!photos('segel').length) return 'Ambil foto segel.'
    if (!photos('sampel').length) return 'Ambil foto sampel.'
  }
  // Bukti bongkar diisi SETELAH "mulai bongkar"; "selesai bongkar" butuh foto, tanda tangan, dan realisasi volume.
  // Sampai di pool: P2H pulang (checklist + selfie) harus sudah tersimpan.
  if (status.value === 'selesai' && returnLeg.value && !s.value.p2h_pulang) return 'Isi P2H pulang (daftar periksa + selfie) dulu sebelum sampai di pool.'
  if (status.value === 'mulai_bongkar') {
    if (!photos('bongkaran').length) return 'Ambil minimal 1 foto bongkaran.'
    if (!s.value.tanda_tangan) return 'Tanda tangan penerima belum disimpan.'
    if (s.value.realisasi_volume_liter == null) return 'Isi realisasi volume.'
  }
  return ''
})

async function load() {
  try {
    s.value = await getShipment(props.id); catatan.value = catatan.value || s.value.catatan || ''
    drive.sync(s.value) // penghitung waktu menyetir tahu tahap & waktunya
    const saved = s.value.pretrip_checklist
    if (saved && !checklistLoaded) { checklistLoaded = true; p2h.value = fromSaved(saved) }
    if (s.value.status === 'open') {
      // Gagal (offline) -> jangan menghalangi driver; server tetap menerima.
      try { otherRunning.value = (await listShipments({ status: 'open', per_page: 50 })).data.find((x) => isRunning(x) && String(x.id_dsd) !== String(props.id)) || null } catch { otherRunning.value = null }
    } else otherRunning.value = null
  }
  catch (e) { error.value = errorMessage(e) } finally { loading.value = false }
}

async function advance() {
  busy.value = true; error.value = ''; info.value = ''
  try {
    info.value = 'Mencari lokasi GPS…'
    const pos = await getPosition()
    info.value = ''
    if (!pos) throw new Error('GPS')
    // Verifikasi ulang di sini (bukan hanya di tampilan): posisi segar, radius sama.
    const t = geoTarget.value
    if (t) {
      const g = evalGeofence(pos, t.pt)
      if (g.state === 'outside') throw Object.assign(new Error('GEO'), { userMessage: `Anda ${fmtDistance(g.dist)} dari ${t.label}. Masuk radius ${GEOFENCE_M} m untuk melanjutkan.` })
      if (g.state === 'weak') throw Object.assign(new Error('GEO'), { userMessage: `Akurasi GPS rendah (±${Math.round(g.acc)} m). Pindah ke area terbuka lalu coba lagi.` })
    }
    if (next.value.to === 'mulai') {
      if (!checklistOk.value) throw Object.assign(new Error('CHK'), { userMessage: 'Lengkapi daftar periksa P2H (tanpa butir X, segel sesuai) untuk memulai.' })
      if (!selfieOk.value) throw Object.assign(new Error('CHK'), { userMessage: 'Ambil selfie P2H berangkat untuk memulai.' })
      await submitP2H(props.id, 'berangkat', p2h.value, selfieB.value) // selfie + checklist; updateOrCreate di server: aman diulang
      selfieB.value = null
    }
    const r = await submit('tracking', props.id, { status: next.value.to, ...pos })
    if (r === 'queued') {
      info.value = 'Offline: tahap disimpan dan dikirim otomatis saat ada sinyal.'
      // Optimistis: lanjutkan UI lokal agar driver tidak terhenti.
      s.value = { ...s.value, status: next.value.to }
    } else await load()
  } catch (e) {
    error.value = e.userMessage || (e.message === 'GPS' ? 'Lokasi tidak tersedia. Aktifkan GPS dan izinkan lokasi untuk situs ini.' : errorMessage(e))
  } finally { busy.value = false }
}

async function sendP2hPulang() {
  if (!checksOk(p2hPulang.value) || !selfiePulang.value) return (error.value = 'Lengkapi daftar periksa P2H pulang dan ambil selfie.')
  sendingPulang.value = true; error.value = ''; info.value = ''
  try {
    const r = await submitP2H(props.id, 'pulang', p2hPulang.value, selfiePulang.value)
    info.value = r === 'queued' ? 'Offline: P2H pulang disimpan, dikirim otomatis saat ada sinyal.' : 'P2H pulang tersimpan.'
    if (r === 'queued') s.value = { ...s.value, p2h_pulang: { ...p2hPulang.value, recorded_at: new Date().toISOString() } }
    else await load()
    selfiePulang.value = null
  } catch (e) { error.value = errorMessage(e) } finally { sendingPulang.value = false }
}
const pulangDue = computed(() => p2hPulangPending(s.value))
const pulangReady = computed(() => checksOk(p2hPulang.value) && !!selfiePulang.value)

async function saveNote() {
  await act(() => submit('note', props.id, { catatan: catatan.value }), 'Catatan tersimpan.')
}
async function saveRealization() {
  if (volume.value === '') return (error.value = 'Volume wajib diisi.')
  const body = { realisasi_volume: Number(volume.value) }
  await act(() => submit('realization', props.id, body), 'Realisasi tersimpan.')
}
async function saveException() {
  if (!exc.value.catatan.trim()) return (error.value = 'Catatan kendala wajib diisi.')
  const pos = await getPosition(6000)
  const body = {
    jenis: exc.value.jenis, catatan: exc.value.catatan,
    volume_realisasi: exc.value.volume_realisasi === '' ? null : Number(exc.value.volume_realisasi),
    latitude: pos?.latitude, longitude: pos?.longitude,
  }
  await act(() => submit('exception', props.id, body), 'Kendala dilaporkan.')
  showExc.value = false
}
async function act(fn, okMsg) {
  busy.value = true; error.value = ''; info.value = ''
  try { const r = await fn(); info.value = r === 'queued' ? 'Offline: disimpan, akan terkirim otomatis.' : okMsg; await load() }
  catch (e) { error.value = errorMessage(e) } finally { busy.value = false }
}

// Jejak lokasi dikelola store `tracker` (berjalan di semua halaman, titik tersimpan di HP bila offline).
// HANYA saat aplikasi terbuka & shipment berjalan (batasan PWA, tanpa background).
const tracker = useTracker()
function running() { return ['mulai', 'tiba_terminal', 'mulai_loading', 'selesai_muat', 'tiba_customer', 'mulai_bongkar'].includes(status.value) || returnLeg.value }
function syncTracking() {
  if (!s.value) return
  if (running()) tracker.start(props.id)
  else if (status.value === 'sampai_pool' || status.value === 'open') tracker.stop(props.id)
}

watch(() => [status.value, returnLeg.value, s.value?.id_dsd], syncTracking)

// Saat shipment selesai, gulir halus ke kartu perayaan agar driver langsung melihatnya.
watch(done, async (now, was) => {
  if (!now || was) return
  await nextTick()
  document.querySelector('.celebrate')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
})

onMounted(async () => { tickTimer = setInterval(() => (nowTick.value = Date.now()), 5000); await load(); syncTracking() })
onUnmounted(() => clearInterval(tickTimer))
</script>

<template>
  <div class="topbar">
    <button class="iconbtn" aria-label="Kembali" @click="router.back()"><Icon name="back" /></button>
    <div class="tt"><small>Shipment</small><strong>{{ s?.nomor_do || 'Memuat…' }}</strong></div>
    <span class="badge" :class="badge.cls">{{ badge.text }}</span>
  </div>

  <div class="page" v-if="s">
    <div class="card">
      <h2>{{ s.customer }}</h2>
      <div class="muted">{{ s.kendaraan }} · {{ s.produk?.jenis }} {{ s.produk?.merk }} · {{ s.volume_muatan_liter ?? '-' }} L</div>
      <div v-if="s.no_spj" class="muted">No. SPJ: {{ s.no_spj }}</div>
      <div class="muted">Tanggal muat: {{ fmtWib(s.tanggal_loading) }}</div>
      <div v-if="s.segel" class="muted">Segel: {{ s.segel.nomor }} ({{ s.segel.jumlah ?? '-' }})</div>
      <div v-if="s.customer_pic" class="muted">PIC: {{ s.customer_pic.nama }} ·
        <a :href="`tel:${s.customer_pic.telepon}`">{{ s.customer_pic.telepon }}</a></div>
    </div>

    <div class="card">
      <h2>Lokasi</h2>
      <div><strong>Muat:</strong> {{ s.lokasi_muat?.nama || '-' }}<div class="muted">{{ s.lokasi_muat?.alamat }}</div></div>
      <div style="margin-top:8px"><strong>Bongkar:</strong> {{ s.lokasi_bongkar?.nama }}<div class="muted">{{ s.lokasi_bongkar?.alamat }}</div></div>
      <div class="row" style="margin-top:10px">
        <a v-if="s.lokasi_muat?.latitude" class="btn sm ghost" style="text-decoration:none"
          :href="mapsDirectionsUrl(s.lokasi_muat.latitude, s.lokasi_muat.longitude)" target="_blank" rel="noopener"><Icon name="navigate" :size="16" />Arah ke muat</a>
        <a v-if="s.lokasi_bongkar?.latitude" class="btn sm ghost" style="text-decoration:none"
          :href="mapsDirectionsUrl(s.lokasi_bongkar.latitude, s.lokasi_bongkar.longitude)" target="_blank" rel="noopener"><Icon name="navigate" :size="16" />Arah ke bongkar</a>
      </div>
    </div>

    <RestCard v-if="isRunning(s) || returnLeg" />

    <MapPanel v-if="showMap" :depot="depotPt" :customer="custPt" :target="mapTarget" :radius="GEOFENCE_ON ? GEOFENCE_M : 0" :pos="livePos" :gps-state="live.state.value" />
    <div v-else-if="s && !done" class="card map-empty"><Icon name="pin" :size="22" />Peta tidak tersedia: koordinat depot dan customer belum ada di data shipment ini.</div>

    <div class="card">
      <h2>Progres</h2>
      <ul class="steps">
        <li v-for="(p, i) in s.progress" :key="p.status" :class="{ on: p.tercapai, cur: !p.tercapai && (i === 0 || s.progress[i - 1].tercapai) }" :style="{ '--k': i }">
          <span class="dot" />{{ STEP_LABEL[p.status] || p.label }}<span class="time">{{ p.tercapai ? fmtWib(p.waktu) : '' }}</span>
        </li>
      </ul>
    </div>

    <!-- P2H berangkat: sebelum mulai (daftar periksa + selfie) -->
    <div v-if="status === 'open'" class="card">
      <h2>P2H berangkat <span class="req">wajib</span></h2>
      <P2hPanel v-model:checks="p2h" v-model:selfie="selfieB" jenis="berangkat" :plat="s.kendaraan" :shipment-id="props.id" :tipe-opsi="s.tipe_p2h_opsi || []" :kapasitas="s.kapasitas_kl || undefined" />
      <p class="muted" style="margin:12px 0 0">Lengkapi daftar periksa dan ambil selfie sebelum shipment bisa dimulai. Tersimpan otomatis saat Anda memulai; isian sementara juga aman bila aplikasi tertutup.</p>
    </div>

    <!-- Bukti muat -->
    <div v-if="status === 'tiba_terminal'" class="card hint-card"><Icon name="info" :size="22" /><div><b>Anda sudah di lokasi loading</b><div class="muted">Geser "mulai loading" saat pemuatan dimulai. Foto dokumen, segel, dan sampel diisi setelah itu.</div></div></div>
    <div v-if="['mulai_loading', 'selesai_muat', 'tiba_customer', 'mulai_bongkar', 'selesai', 'sampai_pool'].includes(status)" class="card">
      <h2>Bukti loading <span class="req">wajib</span></h2>
      <PhotoSection :shipment-id="id" jenis="surat_jalan" title="Dokumen (surat jalan)" :photos="photos('surat_jalan')" @changed="load" />
      <hr style="border:0;border-top:1px solid var(--line);margin:14px 0" />
      <PhotoSection :shipment-id="id" jenis="segel" title="Segel" :photos="photos('segel')" @changed="load" />
      <hr style="border:0;border-top:1px solid var(--line);margin:14px 0" />
      <PhotoSection :shipment-id="id" jenis="sampel" title="Sampel" :photos="photos('sampel')" @changed="load" />
    </div>

    <!-- Bukti bongkar -->
    <div v-if="status === 'tiba_customer'" class="card hint-card"><Icon name="info" :size="22" /><div><b>Anda sudah di lokasi customer</b><div class="muted">Geser "mulai bongkar" saat pembongkaran dimulai. Foto, tanda tangan, dan realisasi diisi setelah itu.</div></div></div>
    <template v-if="['mulai_bongkar', 'selesai', 'sampai_pool'].includes(status)">
      <div class="card">
        <PhotoSection :shipment-id="id" jenis="bongkaran" title="Foto bongkaran" :photos="photos('bongkaran')" @changed="load" />
        <hr style="border:0;border-top:1px solid var(--line);margin:14px 0" />
        <PhotoSection :shipment-id="id" jenis="meter_akhir" title="Foto meter akhir" :photos="photos('meter_akhir')" @changed="load" />
      </div>
      <div class="card">
        <h2>Realisasi bongkar</h2>
        <label>Volume (liter)</label><input v-model="volume" inputmode="decimal" :placeholder="s.realisasi_volume_liter ?? ''" />
        <button class="btn ghost" style="margin-top:10px" :disabled="busy" @click="saveRealization">Simpan realisasi</button>
        <p v-if="s.realisasi_volume_liter != null" class="muted">Tersimpan: {{ s.realisasi_volume_liter }} L</p>
      </div>
      <div v-if="!done" class="card"><SignaturePanel :shipment-id="id" :existing="s.tanda_tangan" @changed="load" /></div>
      <div v-else-if="s.tanda_tangan" class="card"><h2>Tanda tangan</h2>
        <img :src="assetUrl(s.tanda_tangan.url)" alt="" style="max-width:100%" />
        <div class="muted">{{ s.tanda_tangan.nama_penerima }} {{ s.tanda_tangan.jabatan_penerima ? '· ' + s.tanda_tangan.jabatan_penerima : '' }}</div></div>
    </template>

    <!-- Catatan inline -->
    <div class="card">
      <h2>Catatan</h2>
      <textarea v-model="catatan" rows="3" :disabled="done" @blur="!done && catatan !== (s.catatan || '') && saveNote()" />
    </div>

    <!-- Kendala -->
    <div v-if="!done && status !== 'open'" class="card">
      <button v-if="!showExc" class="btn ghost" @click="showExc = true">Laporkan kendala (partial / ditolak / customer tidak ada)</button>
      <template v-else>
        <h2>Laporan kendala</h2>
        <select v-model="exc.jenis">
          <option value="partial">Bongkar sebagian</option><option value="ditolak">Ditolak customer</option>
          <option value="customer_tidak_ada">Customer tidak ada</option>
        </select>
        <label>Catatan</label><textarea v-model="exc.catatan" rows="3" />
        <label>Volume realisasi (opsional)</label><input v-model="exc.volume_realisasi" inputmode="decimal" />
        <div class="row" style="margin-top:10px"><button class="btn ghost" @click="showExc = false">Batal</button>
          <button class="btn orange" :disabled="busy" @click="saveException">Kirim</button></div>
      </template>
    </div>

    <p v-if="info" class="info muted">{{ info }}</p>
    <p v-if="error" class="err">{{ error }}</p>

    <div v-if="next && (!done || returnLeg)" class="actionbar">
      <p v-if="geo" class="geo" :class="geo.state"><Icon :name="geo.state === 'inside' ? 'check' : geo.state === 'no-target' ? 'info' : geo.state === 'wait' ? 'navigate' : 'pin'" :size="18" /><span>{{ geoText }}</span></p>
      <p v-if="blocker" class="blocker muted"><Icon name="alert" :size="18" />{{ blocker }}</p>
      <SlideConfirm :label="next.label" :disabled="busy || !!blocker || geoBlocks" @confirm="advance" />
    </div>
    <div v-if="done" class="card celebrate"><Confetti /><svg class="bigcheck" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="23" /><path d="M15 27l8 8 14-16" /></svg><h2>Shipment selesai</h2>
      <div class="muted">Durasi total {{ s.durasi_menit?.total ?? '-' }} menit</div></div>
    <div v-if="atPool" class="card celebrate-pool" style="display:flex;gap:12px;align-items:center"><Icon name="check" :size="26" /><div><b>Sudah sampai di pool</b><div class="muted">{{ fmtWib((s.progress || []).find((p) => p.status === 'sampai_pool')?.waktu) }} · perjalanan selesai</div></div></div>
    <div v-if="done && pulangDue" class="card">
      <h2>P2H pulang <span class="req">wajib</span></h2>
      <p class="muted" style="margin:0 0 10px">Setelah selesai bongkar, isi P2H lagi dan ambil selfie sebelum pulang.</p>
      <P2hPanel v-model:checks="p2hPulang" v-model:selfie="selfiePulang" jenis="pulang" :plat="s.kendaraan" :shipment-id="props.id" :tipe-opsi="s.tipe_p2h_opsi || []" :kapasitas="s.kapasitas_kl || undefined" :odo-awal="s.pretrip_checklist?.odometer || undefined" :default-tipe="s.pretrip_checklist?.tipe_template || undefined" />
      <button class="btn orange" style="margin-top:14px" :disabled="!pulangReady || sendingPulang" @click="sendP2hPulang">{{ sendingPulang ? 'Mengirim…' : 'Kirim P2H pulang' }}</button>
      <p v-if="!pulangReady" class="blocker muted" style="margin-top:10px"><Icon name="alert" :size="18" />Lengkapi daftar periksa dan ambil selfie untuk mengirim.</p>
    </div>
    <div v-else-if="done && s.p2h_pulang" class="card" style="display:flex;gap:10px;align-items:center"><Icon name="check" :size="22" /><div><b>P2H pulang tersimpan</b><div class="muted">{{ fmtWib(s.p2h_pulang.recorded_at) }}</div></div></div>
  </div>

  <div v-else class="page"><p v-if="loading" class="muted">Memuat…</p><p v-if="error" class="err">{{ error }}</p></div>
</template>
