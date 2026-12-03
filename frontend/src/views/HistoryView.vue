<script setup>
import { ref, onMounted } from 'vue'
import { listHistory } from '../api/pod'
import { errorMessage } from '../api/client'
import ShipmentCard from '../components/ShipmentCard.vue'
import Icon from '../components/Icon.vue'

const items = ref([]), loading = ref(true), error = ref(''), page = ref(1), last = ref(1)
async function load(p = 1) {
  loading.value = true; error.value = ''
  try {
    const r = await listHistory({ page: p })
    items.value = p === 1 ? r.data : [...items.value, ...r.data]
    page.value = r.meta.current_page; last.value = r.meta.last_page
  } catch (e) { error.value = errorMessage(e) } finally { loading.value = false }
}
onMounted(() => load())
</script>
<template>
  <div class="hero" style="padding-bottom:28px;border-radius:0 0 28px 28px;margin-bottom:16px">
    <div class="row" style="justify-content:flex-start;gap:12px"><img class="brand" src="/icons/logo.png" alt="Orca X" width="38" height="38" /><div><strong style="font-size:22px">Riwayat</strong><div class="hello">Shipment yang sudah selesai</div></div></div>
  </div>
  <p v-if="error" class="err" style="margin:0 16px 14px">{{ error }}</p>
  <template v-if="loading && !items.length"><div class="skel" /><div class="skel" /></template>
  <div v-if="!loading && !items.length && !error" class="empty">
    <div class="ic"><Icon name="history" :size="34" /></div>
    <strong style="color:var(--navy)">Belum ada riwayat</strong>
    <p class="muted">Belum ada shipment selesai.</p>
  </div>
  <ShipmentCard v-for="(s, i) in items" :key="s.id_dsd" :s="s" :i="i" />
  <div v-if="page < last" style="padding:0 16px"><button class="btn ghost" :disabled="loading" @click="load(page + 1)">Muat lebih banyak</button></div>
</template>
