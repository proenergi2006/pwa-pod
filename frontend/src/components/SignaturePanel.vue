<script setup>
import { ref, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import SignaturePad from 'signature_pad'
import { submit } from '../offline/queue'
import { getPositionQuick, assetUrl } from '../utils/geo'
import { errorMessage } from '../api/client'
import Icon from './Icon.vue'

/**
 * Tanda tangan penerima. Bisa DIREVISI jika salah: setelah tersimpan, tampil pratinjau + "Tanda tangan ulang";
 * simpan ulang menggantikan yang lama (backend membuang berkas lama dan mencatatnya di audit log).
 */
const props = defineProps({ shipmentId: [String, Number], existing: Object })
const emit = defineEmits(['changed'])
const canvas = ref(null), nama = ref(''), jabatan = ref(''), busy = ref(false), error = ref('')
const redoing = ref(!props.existing)      // true = kanvas terbuka; false = tampil pratinjau tersimpan
const justSaved = ref(null)               // pratinjau lokal (mis. saat antrean offline belum terkirim)
const queued = ref(false)
let pad = null

function resize() {
  const c = canvas.value
  if (!c) return
  const r = Math.max(window.devicePixelRatio || 1, 1)
  c.width = c.offsetWidth * r; c.height = c.offsetHeight * r
  c.getContext('2d').scale(r, r)
  pad?.clear()
}
async function openPad() {
  await nextTick()
  if (!canvas.value) return
  pad?.off(); pad = new SignaturePad(canvas.value, { penColor: '#111' }); resize()
}
onMounted(() => { if (redoing.value) openPad() })
onBeforeUnmount(() => { pad?.off(); if (justSaved.value) URL.revokeObjectURL(justSaved.value) })
watch(redoing, (v) => v && openPad())
// Data server datang (mis. setelah load): jangan menimpa kanvas yang sedang dipakai mengulang.
watch(() => props.existing, (e) => { if (e && !redoing.value) { queued.value = false } })

function startRedo() {
  error.value = ''
  nama.value = props.existing?.nama_penerima || nama.value
  jabatan.value = props.existing?.jabatan_penerima || jabatan.value
  redoing.value = true
}
function cancelRedo() { error.value = ''; if (props.existing || justSaved.value) redoing.value = false }

async function save() {
  if (pad.isEmpty()) { error.value = 'Tanda tangan masih kosong.'; return }
  if (!nama.value.trim()) { error.value = 'Nama penerima wajib diisi.'; return }
  busy.value = true; error.value = ''
  try {
    const blob = await new Promise((res) => canvas.value.toBlob(res, 'image/png'))
    const pos = await getPositionQuick()
    const r = await submit('signature', props.shipmentId, {
      blob, nama_penerima: nama.value.trim(), jabatan_penerima: jabatan.value.trim(),
      latitude: pos?.latitude, longitude: pos?.longitude,
    })
    queued.value = r === 'queued'
    if (justSaved.value) URL.revokeObjectURL(justSaved.value)
    justSaved.value = queued.value ? URL.createObjectURL(blob) : null
    redoing.value = false
    emit('changed')
  } catch (e) { error.value = errorMessage(e) } finally { busy.value = false }
}
</script>

<template>
  <div>
    <h2>Tanda tangan penerima</h2>

    <!-- Tersimpan: pratinjau + opsi ulang -->
    <div v-if="!redoing" class="sig-saved">
      <img :src="justSaved || assetUrl(existing?.url)" alt="Tanda tangan tersimpan" />
      <div class="muted">{{ existing?.nama_penerima || nama }}<template v-if="existing?.jabatan_penerima || jabatan"> · {{ existing?.jabatan_penerima || jabatan }}</template></div>
      <p v-if="queued" class="info muted">Menunggu terkirim (offline).</p>
      <button class="btn ghost sm" type="button" @click="startRedo"><Icon name="refresh" :size="16" />Tanda tangan ulang</button>
      <p class="muted" style="margin:8px 0 0">Salah atau kurang jelas? Ulangi sebelum menyelesaikan bongkar.</p>
    </div>

    <!-- Kanvas -->
    <template v-else>
      <p v-if="existing" class="muted">Menggantikan tanda tangan yang tersimpan.</p>
      <canvas ref="canvas" class="sig" />
      <label>Nama penerima</label><input v-model="nama" />
      <label>Jabatan (opsional)</label><input v-model="jabatan" />
      <p v-if="error" class="err">{{ error }}</p>
      <div class="row" style="margin-top:10px">
        <button class="btn ghost" type="button" @click="pad.clear()">Hapus coretan</button>
        <button class="btn" type="button" :disabled="busy" @click="save">{{ busy ? 'Menyimpan…' : existing ? 'Simpan ulang' : 'Simpan' }}</button>
      </div>
      <button v-if="existing || justSaved" class="btn ghost" type="button" style="margin-top:8px" @click="cancelRedo">Batal, pakai yang tersimpan</button>
    </template>
  </div>
</template>
