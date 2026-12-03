<script setup>
import { useDriveGuard } from '../composables/useDriveGuard'
import { useRouter } from 'vue-router'
import Icon from './Icon.vue'
const g = useDriveGuard(), router = useRouter()
function rest() { const id = g.alert.value?.id; g.startBreak(); if (id) router.push({ name: 'shipment', params: { id: String(id) } }) }
</script>
<template>
  <!-- Wajib istirahat (>= 4 jam): modal yang harus ditanggapi -->
  <div v-if="g.alert.value?.level === 'must'" class="sheet-bg drive-bg" role="alertdialog" aria-label="Wajib istirahat">
    <div class="sheet drive-must">
      <div class="dm-ic"><Icon name="alert" :size="34" /></div>
      <h2>Saatnya istirahat</h2>
      <p>{{ g.alert.value.text }}</p>
      <button class="btn orange" @click="rest"><Icon name="pause" :size="18" />Mulai istirahat</button>
      <button class="btn ghost" style="margin-top:8px" @click="g.dismiss()">Ingatkan lagi 1 jam</button>
    </div>
  </div>
  <!-- Pengingat tiap jam (< 4 jam): banner singkat -->
  <div v-else-if="g.alert.value" class="drive-info" role="status" @click="g.dismiss()">
    <Icon name="history" :size="20" /><span>{{ g.alert.value.text }}</span><b>Tutup</b>
  </div>
</template>
