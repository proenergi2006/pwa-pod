<script setup>
import { computed } from 'vue'
import { NEXT_STEP, stepsDone, statusLabel } from '../utils/status'
import Icon from './Icon.vue'
const props = defineProps({ s: Object })
const done = computed(() => stepsDone(props.s))
const total = computed(() => props.s.progress?.length || 5)
</script>
<template>
  <router-link :to="{ name: 'shipment', params: { id: s.id_dsd } }" class="resume">
    <span class="rs-glow" />
    <div class="row">
      <span class="live"><i class="dot" />Sedang berjalan</span>
      <span class="rs-no">{{ s.nomor_do }}</span>
    </div>
    <div class="rs-cust">{{ s.customer }}</div>
    <div class="rs-route"><Icon name="pin" :size="15" />{{ s.lokasi_muat?.nama || 'Lokasi muat' }}<span class="arrow">→</span>{{ s.lokasi_bongkar?.nama }}</div>
    <div class="rs-bar" :aria-label="`Tahap ${done} dari ${total}`">
      <i v-for="n in total" :key="n" :class="{ on: n <= done, cur: n === done + 1 }" />
    </div>
    <div class="rs-next"><span>{{ statusLabel(s.status).text }}</span><b>Berikutnya: {{ NEXT_STEP[s.status] }}</b></div>
    <span class="btn orange rs-cta">Lanjutkan<Icon name="chevrons" :size="20" /></span>
  </router-link>
</template>
