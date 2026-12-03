<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import Icon from './Icon.vue'
import { loadFace, analyse, describe, averageDescriptor, FACE_MOCK } from '../utils/face'

/**
 * Pindai wajah dengan cek "hidup" (liveness): sistem meminta kedipkan mata ATAU menoleh, lalu mengambil
 * embedding saat wajah menghadap lurus. Foto/layar diam tidak bisa berkedip atau menoleh sesuai perintah acak.
 * Emit `done(descriptor)` (128 angka) atau `fail(pesan)`. Tidak ada foto yang disimpan/dikirim.
 */
const props = defineProps({ samples: { type: Number, default: 1 } }) // pendaftaran: 3 sampel dirata-rata
const emit = defineEmits(['done', 'fail'])

const video = ref(null)
const msg = ref('Menyiapkan kamera…'), tone = ref('info'), pct = ref(0), phase = ref('load') // load|find|challenge|hold|ok
let stream = null, stopped = false, faceapi = null

function stop() { stopped = true; stream?.getTracks().forEach((t) => t.stop()); stream = null }
onBeforeUnmount(stop)
const say = (m, t = 'info') => { msg.value = m; tone.value = t }
const wait = (ms) => new Promise((r) => setTimeout(r, ms))

async function run() {
  if (FACE_MOCK) { phase.value = 'find'; say('Mode uji: tekan tombol simulasi'); return }
  try {
    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 640 } }, audio: false })
  } catch (e) {
    return emit('fail', e?.name === 'NotAllowedError' ? 'Izin kamera ditolak. Aktifkan izin kamera untuk situs ini.' : 'Kamera depan tidak bisa dibuka.')
  }
  video.value.srcObject = stream; await video.value.play().catch(() => {})
  say('Memuat pengenal wajah…')
  try { faceapi = await loadFace() } catch { stop(); return emit('fail', 'Gagal memuat pengenal wajah. Periksa koneksi lalu coba lagi.') }
  if (stopped) return
  loop()
}

async function loop() {
  phase.value = 'find'
  // Tantangan acak agar tidak bisa dijawab dengan video rekaman yang sama berulang kali.
  const challenge = Math.random() < 0.5 ? 'blink' : 'turn'
  let step = 'center', sawOpen = false, t0 = performance.now(), held = [], lastSeen = 0, maxEar = 0
  say('Posisikan wajah di dalam lingkaran')
  while (!stopped) {
    const r = await analyse(faceapi, video.value).catch(() => ({ n: 0 }))
    if (stopped) return
    // Saat mata terpejam/kepala menoleh detektor sering kehilangan wajah sesaat: itu bagian dari tantangan, jangan di-reset.
    if (r.n === 0 && (step === 'challenge' || step === 'back') && performance.now() - lastSeen < 1200) {
      if (step === 'challenge' && challenge === 'blink' && sawOpen) { step = 'back'; say('Bagus! Hadap lurus lagi', 'ok') }
      await wait(100); continue
    }
    if (r.n === 0) { say('Wajah tidak terdeteksi. Cari tempat lebih terang.', 'warn'); step = 'center'; held = []; pct.value = 0; phase.value = 'find'; await wait(150); continue }
    if (r.n === 1) lastSeen = performance.now()
    if (r.n > 1) { say('Hanya satu wajah yang boleh terlihat.', 'warn'); await wait(150); continue }
    if (r.box.width < r.vw * 0.28) { say('Dekatkan wajah ke kamera', 'warn'); await wait(150); continue }
    const frontal = r.yaw > 0.4 && r.yaw < 0.6 && r.ear > 0.2

    if (step === 'center') {
      if (!frontal) { say('Hadap lurus ke kamera'); await wait(120); continue }
      step = 'challenge'; t0 = performance.now(); sawOpen = false; maxEar = r.ear; phase.value = 'challenge'
    }
    if (step === 'challenge') {
      say(challenge === 'blink' ? 'Kedipkan mata Anda' : 'Tolehkan kepala ke samping sebentar', 'act')
      if (challenge === 'blink') {
        if (r.ear > 0.25) sawOpen = true
        maxEar = Math.max(maxEar, r.ear)
        // Kedip = mata menutup jelas dibanding bukaan terbesar (lebih tahan beda bentuk mata/kacamata).
        if (sawOpen && (r.ear < 0.19 || r.ear < maxEar * 0.7)) { step = 'back'; say('Bagus! Hadap lurus lagi', 'ok') }
      } else if (r.yaw < 0.33 || r.yaw > 0.67) { step = 'back'; say('Bagus! Hadap lurus lagi', 'ok') }
      if (step === 'challenge' && performance.now() - t0 > 9000) { say('Waktu habis, ulangi', 'warn'); return loop() }
    } else if (step === 'back') {
      if (frontal && r.ear > 0.25) { step = 'hold'; phase.value = 'hold' }
    }
    if (step === 'hold') {
      const d = await describe(faceapi, video.value).catch(() => null)
      if (stopped) return
      if (d && frontal) { held.push(d); pct.value = Math.round((held.length / props.samples) * 100); say('Tahan sebentar…', 'ok') }
      else { held = []; pct.value = 0; step = 'back' }
      if (held.length >= props.samples) {
        phase.value = 'ok'; say('Wajah terverifikasi', 'ok'); stop()
        return emit('done', averageDescriptor(held))
      }
      await wait(250); continue
    }
    await wait(90)
  }
}

onMounted(run)
// Hanya build uji (VITE_FACE_MOCK=1): lewati kamera/ML dan kirim vektor yang disuntikkan test.
function simulate() { emit('done', window.__FACE_DESC__ || Array.from({ length: 128 }, (_, i) => 0.1 + (i % 7) * 0.01)) }
</script>

<template>
  <div class="fscan" :class="[phase, tone]">
    <div class="fring">
      <video v-show="!FACE_MOCK" ref="video" playsinline muted autoplay class="fvideo" />
      <div v-if="FACE_MOCK" class="fmock"><Icon name="user" :size="56" /></div>
      <svg class="fprog" viewBox="0 0 100 100"><circle cx="50" cy="50" r="48" pathLength="100" :stroke-dasharray="`${pct} 100`" /></svg>
    </div>
    <p class="fmsg" role="status">{{ msg }}</p>
    <button v-if="FACE_MOCK" type="button" class="btn orange sm" data-test="face-sim" @click="simulate">Simulasi wajah (uji)</button>
  </div>
</template>

<style scoped>
.fscan { display: grid; place-items: center; gap: 12px; padding: 4px 0 8px }
.fring { position: relative; width: 220px; height: 220px; border-radius: 50%; overflow: hidden; background: #0b1f3a; box-shadow: 0 0 0 4px rgba(255, 122, 0, .35) }
.fscan.challenge .fring { box-shadow: 0 0 0 4px #ff7a00, 0 0 24px rgba(255, 122, 0, .6); animation: fpulse 1s ease-in-out infinite }
.fscan.ok .fring { box-shadow: 0 0 0 4px #1fb86a }
.fvideo { width: 100%; height: 100%; object-fit: cover; transform: scaleX(-1) }
.fmock { width: 100%; height: 100%; display: grid; place-items: center; color: #fff }
.fprog { position: absolute; inset: 0; transform: rotate(-90deg); pointer-events: none }
.fprog circle { fill: none; stroke: #1fb86a; stroke-width: 3; transition: stroke-dasharray .25s }
.fmsg { margin: 0; font-weight: 600; text-align: center; min-height: 1.4em }
.fscan.warn .fmsg { color: #d94a2b } .fscan.ok .fmsg { color: #1fb86a }
@keyframes fpulse { 50% { transform: scale(1.03) } }
</style>
