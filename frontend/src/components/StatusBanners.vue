<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { listQueue, onQueueChange, discard, flush } from '../offline/queue'

/**
 * Banner offline / antrean aksi. Sengaja komponen terpisah: perubahan status jaringan/antrean
 * tidak boleh memicu render ulang App.vue, karena itu bisa membuat ulang halaman yang sedang
 * tampil (dan menghapus isian driver) saat transisi halaman masih berjalan.
 */
const queue = ref([])
const online = ref(navigator.onLine)
const stuck = computed(() => queue.value.find((i) => i.error))
let off
const setOn = () => (online.value = true), setOff = () => (online.value = false)
onMounted(async () => {
  queue.value = await listQueue()
  off = onQueueChange((i) => (queue.value = i))
  window.addEventListener('online', setOn); window.addEventListener('offline', setOff)
})
onUnmounted(() => { off?.(); window.removeEventListener('online', setOn); window.removeEventListener('offline', setOff) })
</script>

<template>
  <div class="banners">
    <div v-if="!online" class="banner">Offline — aksi disimpan dan dikirim otomatis saat ada sinyal.</div>
    <div v-if="queue.length && !stuck" class="banner">
      <span>{{ queue.length }} aksi menunggu terkirim</span>
      <a href="#" @click.prevent="flush">Kirim sekarang</a>
    </div>
    <div v-if="stuck" class="banner bad">
      <span>Ditolak server: {{ stuck.error }} ({{ stuck.kind }})</span>
      <a href="#" @click.prevent="discard(stuck.id)">Buang</a>
    </div>
  </div>
</template>
