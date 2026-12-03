<script setup>
import { fmtWib } from '../utils/geo'
import { statusLabel } from '../utils/status'
import Icon from './Icon.vue'
const props = defineProps({ s: Object, i: { type: Number, default: 0 }, fresh: Boolean, block: { type: String, default: '' } })
defineEmits(['start'])
const cls = () => ({ 's-done': props.s.status === 'selesai', 's-open': props.s.status === 'open', 'is-new': props.fresh })
</script>
<template>
  <div class="scard" :class="cls()" :style="{ '--i': Math.min(i, 8) }">
    <router-link :to="{ name: 'shipment', params: { id: s.id_dsd } }" class="sc-main">
      <div class="row"><span class="no">{{ s.nomor_do }}</span>
        <span class="badge" :class="statusLabel(s.status).cls">{{ statusLabel(s.status).text }}</span></div>
      <div class="cust">{{ s.customer }}</div>
      <div class="route"><span class="dot" /><span class="line" /><span class="dot end" /></div>
      <div class="route-names"><span>{{ s.lokasi_muat?.nama || 'Lokasi muat' }}</span><span style="text-align:right">{{ s.lokasi_bongkar?.nama }}</span></div>
      <div class="chips">
        <span class="chip"><Icon name="truck" :size="14" />{{ s.kendaraan || '-' }}</span>
        <span class="chip"><Icon name="box" :size="14" />{{ s.produk?.jenis || '-' }}<template v-if="s.volume_muatan_liter"> · {{ Number(s.volume_muatan_liter).toLocaleString('id-ID') }} L</template></span>
        <span class="chip"><Icon name="history" :size="14" />{{ fmtWib(s.tanggal_loading) }}</span>
      </div>
    </router-link>
    <div v-if="s.status === 'open'" class="sc-actions">
      <button class="btn orange sm" :disabled="!!block" @click="$emit('start', s)"><Icon name="play" :size="16" />Mulai</button>
      <span v-if="block" class="muted"><Icon name="alert" :size="13" /> {{ block }}</span>
    </div>
  </div>
</template>
