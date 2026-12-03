<script setup>
import { computed, ref } from 'vue'
import { useDriveGuard } from '../composables/useDriveGuard'
import Icon from './Icon.vue'

const props = defineProps({ compact: Boolean })
const g = useDriveGuard()
const perm = ref(typeof Notification === 'undefined' ? 'unsupported' : Notification.permission)
const fmt = (ms) => { const m = Math.floor(ms / 60000), h = Math.floor(m / 60); return h ? `${h} j ${m % 60} mnt` : `${m} mnt` }
const pct = computed(() => Math.min(100, (g.driveMs.value / (g.LIMIT_H * 3600000)) * 100))
const tone = computed(() => (g.driveMs.value >= g.LIMIT_H * 3600000 ? 'bad' : g.driveMs.value >= (g.LIMIT_H - 1) * 3600000 ? 'warn' : 'ok'))
const brk = computed(() => { const m = Math.floor(g.breakMs.value / 60000), s = Math.floor((g.breakMs.value % 60000) / 1000); return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}` })
const enough = computed(() => g.breakMs.value >= g.REST_MIN * 60000)
async function enable() { perm.value = await g.askPermission() }
</script>

<template>
  <section v-if="g.active.value" class="rest" :class="[tone, { onbreak: !!g.onBreak.value, compact }]">
    <template v-if="!g.onBreak.value">
      <div class="rest-top"><span class="rest-ic"><Icon name="truck" :size="20" /></span>
        <div><small>Menyetir sejak istirahat terakhir</small><b>{{ fmt(g.driveMs.value) }}</b></div>
        <button class="btn sm" :class="tone === 'ok' ? 'ghost' : 'orange'" @click="g.startBreak()"><Icon name="pause" :size="16" />Jeda istirahat</button></div>
      <div class="rest-bar"><i :style="{ width: pct + '%' }" /></div>
      <p class="rest-note">{{ g.remainingMs.value ? `Istirahat wajib dalam ${fmt(g.remainingMs.value)} (maks. ${g.LIMIT_H} jam menyetir).` : `Batas ${g.LIMIT_H} jam terlampaui — istirahat sekarang.` }}</p>
    </template>
    <template v-else>
      <div class="rest-top"><span class="rest-ic"><Icon name="pause" :size="20" /></span>
        <div><small>Sedang istirahat</small><b class="mono">{{ brk }}</b></div>
        <button class="btn sm orange" @click="g.endBreak()">Selesai istirahat</button></div>
      <p class="rest-note">{{ enough ? 'Cukup: penghitung menyetir akan di-reset.' : `Istirahat dihitung cukup bila minimal ${g.REST_MIN} menit.` }}</p>
    </template>
    <button v-if="!compact && perm === 'default'" class="rest-perm" @click="enable">Aktifkan notifikasi pengingat istirahat</button>
    <p v-else-if="!compact && perm === 'denied'" class="rest-note dim">Notifikasi sistem dimatikan; pengingat hanya muncul di dalam aplikasi.</p>
  </section>
</template>
