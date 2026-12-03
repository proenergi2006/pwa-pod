<script setup>
import { ref, onBeforeUnmount } from 'vue'
import Icon from './Icon.vue'

/**
 * Selfie langsung dari KAMERA DEPAN (getUserMedia) — bukan pilih dari galeri — agar bukti P2H benar-benar diambil
 * saat itu. Foto diberi cap tanggal-jam di pojok sebagai penanda. Bila kamera tidak tersedia/ditolak, jatuh ke
 * input kamera bawaan HP (capture=user), yang pada sebagian HP masih menawarkan galeri.
 * v-model = Blob JPEG (atau null).
 */
const blob = defineModel({ type: Object, default: null })
const props = defineProps({ label: { type: String, default: 'Foto selfie' } })
const phase = ref(blob.value ? 'preview' : 'idle') // idle | live | preview | error
const err = ref(''), previewUrl = ref(''), fallback = ref(false)
const video = ref(null), fileIn = ref(null)
let stream = null

const OUT = 640
function stop() { stream?.getTracks().forEach((t) => t.stop()); stream = null }
onBeforeUnmount(() => { stop(); if (previewUrl.value) URL.revokeObjectURL(previewUrl.value) })

async function open() {
  err.value = ''
  if (!navigator.mediaDevices?.getUserMedia) { fallback.value = true; err.value = 'Kamera langsung tidak tersedia di perangkat ini. Pakai kamera bawaan.'; phase.value = 'error'; return }
  try {
    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 960 }, height: { ideal: 960 } }, audio: false })
    phase.value = 'live'
    await new Promise((r) => setTimeout(r, 0)) // tunggu <video> dirender
    video.value.srcObject = stream; await video.value.play().catch(() => {})
  } catch (e) {
    fallback.value = true; phase.value = 'error'
    err.value = e?.name === 'NotAllowedError' ? 'Izin kamera ditolak. Aktifkan izin kamera untuk situs ini, atau pakai kamera bawaan.' : 'Kamera tidak bisa dibuka. Pakai kamera bawaan.'
  }
}

function stamp(ctx, size) {
  const t = new Date().toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) + ' WIB'
  ctx.font = `600 ${Math.round(size * 0.04)}px sans-serif`
  const w = ctx.measureText(t).width + size * 0.04
  ctx.fillStyle = 'rgba(0,0,0,.55)'; ctx.fillRect(0, size - size * 0.075, w, size * 0.075)
  ctx.fillStyle = '#fff'; ctx.fillText(t, size * 0.02, size - size * 0.022)
}
function setBlob(b) {
  blob.value = b
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = URL.createObjectURL(b); phase.value = 'preview'
}
function shoot() {
  const v = video.value, s = Math.min(v.videoWidth, v.videoHeight) || OUT
  const c = document.createElement('canvas'); c.width = c.height = OUT
  const ctx = c.getContext('2d')
  ctx.drawImage(v, (v.videoWidth - s) / 2, (v.videoHeight - s) / 2, s, s, 0, 0, OUT, OUT) // pangkas persegi tengah, TIDAK dicerminkan
  stamp(ctx, OUT)
  c.toBlob((b) => { if (b) { stop(); setBlob(b) } }, 'image/jpeg', 0.85)
}
async function fromFile(e) {
  const f = e.target.files?.[0]; e.target.value = ''
  if (!f) return
  try {
    const bmp = await createImageBitmap(f, { imageOrientation: 'from-image' }), s = Math.min(bmp.width, bmp.height)
    const c = document.createElement('canvas'); c.width = c.height = OUT
    const ctx = c.getContext('2d'); ctx.drawImage(bmp, (bmp.width - s) / 2, (bmp.height - s) / 2, s, s, 0, 0, OUT, OUT); stamp(ctx, OUT)
    c.toBlob((b) => b && setBlob(b), 'image/jpeg', 0.85)
  } catch { err.value = 'File itu bukan gambar yang valid.' }
}
function retake() { blob.value = null; if (previewUrl.value) { URL.revokeObjectURL(previewUrl.value); previewUrl.value = '' } fallback.value ? ((phase.value = 'error'), fileIn.value?.click()) : open() }
</script>

<template>
  <div class="selfie">
    <div class="selfie-stage" :class="phase">
      <video v-show="phase === 'live'" ref="video" playsinline muted autoplay class="selfie-video" />
      <img v-if="phase === 'preview' && previewUrl" :src="previewUrl" alt="Selfie" class="selfie-img" />
      <div v-if="phase === 'idle'" class="selfie-empty"><Icon name="user" :size="44" /><span>{{ props.label }} wajib</span></div>
      <div v-if="phase === 'error'" class="selfie-empty"><Icon name="alert" :size="36" /><span>{{ err }}</span></div>
    </div>
    <div class="selfie-actions">
      <button v-if="phase === 'idle'" type="button" class="btn orange sm" @click="open"><Icon name="camera" :size="18" />Buka kamera depan</button>
      <button v-else-if="phase === 'live'" type="button" class="btn orange sm" @click="shoot"><Icon name="camera" :size="18" />Ambil selfie</button>
      <template v-else-if="phase === 'preview'"><span class="selfie-ok"><Icon name="check" :size="18" />Selfie tersimpan</span><button type="button" class="btn ghost sm" @click="retake">Ulangi</button></template>
      <template v-else><button type="button" class="btn orange sm" @click="open">Coba kamera lagi</button><button type="button" class="btn ghost sm" @click="fileIn.click()">Kamera bawaan</button></template>
    </div>
    <input ref="fileIn" type="file" accept="image/*" capture="user" hidden @change="fromFile" />
  </div>
</template>
