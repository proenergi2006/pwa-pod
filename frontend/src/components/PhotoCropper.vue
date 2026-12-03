<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import Icon from './Icon.vue'

/** Atur foto profil: geser untuk memosisikan, cubit/slider untuk zoom. Hasil: JPEG persegi 640px. */
const props = defineProps({ file: { type: Blob, required: true } })
const emit = defineEmits(['done', 'cancel'])
const V = 280, OUT = 640, MAX_ZOOM = 4
const cv = ref(null), zoom = ref(1), err = ref(''), ready = ref(false), busy = ref(false)
let bmp = null, ox = 0, oy = 0
const pointers = new Map()
let lastDist = 0

const base = () => Math.max(V / bmp.width, V / bmp.height) // minimal menutupi seluruh bingkai
function clamp() {
  const s = base() * zoom.value
  const mx = Math.max(0, (bmp.width * s - V) / 2), my = Math.max(0, (bmp.height * s - V) / 2)
  ox = Math.min(mx, Math.max(-mx, ox)); oy = Math.min(my, Math.max(-my, oy))
}
function draw(ctx, size) {
  const k = size / V, s = base() * zoom.value * k
  ctx.save(); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, size, size)
  ctx.translate(size / 2 + ox * k, size / 2 + oy * k); ctx.scale(s, s)
  ctx.imageSmoothingQuality = 'high'; ctx.drawImage(bmp, -bmp.width / 2, -bmp.height / 2); ctx.restore()
}
function render() {
  if (!bmp || !cv.value) return
  clamp(); const c = cv.value, ctx = c.getContext('2d')
  ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, c.width, c.height); draw(ctx, c.width)
}
const setZoom = (z) => { zoom.value = Math.min(MAX_ZOOM, Math.max(1, z)); render() }

function down(e) { cv.value.setPointerCapture(e.pointerId); pointers.set(e.pointerId, { x: e.clientX, y: e.clientY }); if (pointers.size === 2) lastDist = dist() }
function move(e) {
  const p = pointers.get(e.pointerId); if (!p) return
  const dx = e.clientX - p.x, dy = e.clientY - p.y
  pointers.set(e.pointerId, { x: e.clientX, y: e.clientY })
  if (pointers.size === 2) { const d = dist(); if (lastDist) setZoom(zoom.value * (d / lastDist)); lastDist = d }
  else { ox += dx; oy += dy; render() }
}
const up = (e) => { pointers.delete(e.pointerId); lastDist = 0 }
const dist = () => { const [a, b] = [...pointers.values()]; return Math.hypot(a.x - b.x, a.y - b.y) }
const wheel = (e) => { e.preventDefault(); setZoom(zoom.value * (e.deltaY < 0 ? 1.08 : 0.93)) }

onMounted(async () => {
  try {
    bmp = await createImageBitmap(props.file, { imageOrientation: 'from-image' }) // hormati rotasi EXIF
    const dpr = Math.min(window.devicePixelRatio || 1, 3)
    cv.value.width = cv.value.height = Math.round(V * dpr)
    ready.value = true; render()
  } catch { err.value = 'File itu bukan gambar yang bisa dibuka. Pilih foto JPG/PNG.' }
})
onBeforeUnmount(() => bmp?.close?.())

function save() {
  busy.value = true
  const out = document.createElement('canvas'); out.width = out.height = OUT
  draw(out.getContext('2d'), OUT)
  out.toBlob((b) => (b ? emit('done', b) : ((err.value = 'Gagal memproses foto.'), (busy.value = false))), 'image/jpeg', 0.88)
}
</script>

<template>
  <div class="sheet-bg" @click.self="!busy && emit('cancel')">
    <div class="sheet crop" role="dialog" aria-label="Atur foto profil">
      <h2 style="font-size:18px;text-align:center">Atur foto profil</h2>
      <p v-if="!err" class="muted" style="text-align:center;margin:0 0 12px">Geser untuk memosisikan, cubit atau pakai slider untuk zoom.</p>
      <p v-if="err" class="err">{{ err }}</p>
      <div v-else class="crop-stage" :class="{ ready }" :style="{ width: V + 'px', height: V + 'px' }">
        <canvas ref="cv" class="crop-cv" :style="{ width: V + 'px', height: V + 'px' }" @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up" @wheel="wheel" />
        <span class="crop-ring" />
      </div>
      <div v-if="!err" class="crop-zoom">
        <button class="iconbtn" aria-label="Perkecil" @click="setZoom(zoom - 0.25)"><Icon name="minus" :size="18" /></button>
        <input type="range" min="1" :max="MAX_ZOOM" step="0.01" :value="zoom" aria-label="Zoom" @input="setZoom(+$event.target.value)" />
        <button class="iconbtn" aria-label="Perbesar" @click="setZoom(zoom + 0.25)"><Icon name="plus" :size="18" /></button>
      </div>
      <div class="row" style="margin-top:16px">
        <button class="btn ghost" :disabled="busy" @click="emit('cancel')">Batal</button>
        <button v-if="!err" class="btn orange" :disabled="!ready || busy" @click="save">{{ busy ? 'Memproses…' : 'Simpan' }}</button>
      </div>
    </div>
  </div>
</template>
