<script setup>
import { ref } from 'vue'
import { submit } from '../offline/queue'
import { deletePhoto } from '../api/pod'
import { compressImage, getPositionQuick, assetUrl } from '../utils/geo'
import { errorMessage } from '../api/client'
import Icon from './Icon.vue'

const props = defineProps({
  shipmentId: [String, Number], jenis: String, title: String,
  photos: { type: Array, default: () => [] },
})
const emit = defineEmits(['changed'])
const input = ref(null), busy = ref(false), error = ref(''), pending = ref(0)

async function picked(e) {
  const file = e.target.files?.[0]
  e.target.value = ''
  if (!file) return
  busy.value = true; error.value = ''
  try {
    const [blob, pos] = await Promise.all([compressImage(file), getPositionQuick()])
    const r = await submit('photo', props.shipmentId, {
      blob, jenis_foto: props.jenis, latitude: pos?.latitude, longitude: pos?.longitude,
    })
    if (r === 'queued') pending.value++
    emit('changed')
  } catch (err) { error.value = errorMessage(err) } finally { busy.value = false }
}
async function remove(id) {
  if (!confirm('Hapus foto ini?')) return
  try { await deletePhoto(props.shipmentId, id); emit('changed') } catch (err) { error.value = errorMessage(err) }
}
</script>
<template>
  <div>
    <div class="row"><h2>{{ title }} ({{ photos.length }})</h2>
      <button class="btn sm ghost" :disabled="busy" @click="input.click()"><Icon name="camera" :size="18" />{{ busy ? '…' : 'Foto' }}</button></div>
    <!-- capture=environment: buka kamera belakang langsung; galeri tidak ditawarkan di sebagian besar HP -->
    <input ref="input" type="file" accept="image/*" capture="environment" hidden @change="picked" />
    <p v-if="pending" class="info muted">{{ pending }} foto menunggu terkirim (offline)</p>
    <p v-if="error" class="err">{{ error }}</p>
    <div class="thumbs">
      <div v-for="p in photos" :key="p.id" @click="remove(p.id)" title="Ketuk untuk hapus">
        <img :src="assetUrl(p.url)" alt="" />
        <div v-if="p.lokasi_valid === false" class="warnpill">Jauh dari tujuan</div>
      </div>
    </div>
  </div>
</template>
