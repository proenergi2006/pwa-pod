<script setup>
import { computed } from 'vue'
import Icon from './Icon.vue'
import { agoLabel } from '../utils/time'

/** Laporan pengiriman sebulan (presentasi saja; data dari useMonthReport). */
const props = defineProps({ r: Object, offset: Number, loading: Boolean, failed: Boolean, at: Number })
defineEmits(['offset'])
const dur = (m) => (m == null ? '-' : m >= 60 ? `${Math.floor(m / 60)} j ${m % 60} mnt` : `${m} mnt`)
const max = computed(() => Math.max(1, ...props.r.perDay))
const vol = computed(() => Number(props.r.volume).toLocaleString('id-ID'))
</script>
<template>
  <section class="mr card">
    <div class="row">
      <h2 style="margin:0">Laporan pengiriman</h2>
      <div class="seg mini" role="tablist"><button :class="{ on: offset === 0 }" role="tab" @click="$emit('offset', 0)">Bulan ini</button><button :class="{ on: offset === -1 }" role="tab" @click="$emit('offset', -1)">Bulan lalu</button></div>
    </div>
    <p class="muted" style="margin:6px 0 12px">{{ r.label }} <span v-if="loading">· memuat…</span><span v-else-if="failed" class="bad"> · gagal memperbarui</span><span v-else-if="at"> · {{ agoLabel(at) }}</span></p>
    <div class="mr-grid">
      <div class="mr-tile big"><b>{{ r.count }}</b><span>Pengiriman selesai</span></div>
      <div class="mr-tile"><b>{{ vol }}</b><span>Total volume (L)</span></div>
      <div class="mr-tile"><b>{{ dur(r.avgMin) }}</b><span>Rata-rata durasi</span></div>
      <div class="mr-tile" :class="{ good: r.onTimePct >= 80, warn: r.onTimePct !== null && r.onTimePct < 80 }"><b>{{ r.onTimePct === null ? '-' : r.onTimePct + '%' }}</b><span>Tepat waktu</span></div>
    </div>
    <div v-if="r.count" class="mr-bars" :aria-label="`Pengiriman per hari, ${r.label}`">
      <i v-for="(n, i) in r.perDay" :key="i" :title="`Tgl ${i + 1}: ${n}`" :style="{ height: n ? Math.max(14, (n / max) * 100) + '%' : '4px' }" :class="{ on: n }" />
    </div>
    <p v-else-if="!loading" class="muted" style="text-align:center;margin:10px 0 0">Belum ada pengiriman selesai pada bulan ini.</p>
    <router-link v-if="r.count" to="/history" class="mr-link">Lihat riwayat <Icon name="chevrons" :size="16" /></router-link>
  </section>
</template>
