<script setup>
import { ref, computed } from 'vue'
import SlideConfirm from './SlideConfirm.vue'
import P2hPanel from './P2hPanel.vue'
import Icon from './Icon.vue'
import { emptyChecks, checksOk } from '../utils/p2h'
defineProps({ s: Object, busy: Boolean, error: String })
const emit = defineEmits(['confirm', 'cancel'])
const checks = ref(emptyChecks()), selfie = ref(null)
const ready = computed(() => checksOk(checks.value) && !!selfie.value)
</script>
<template>
  <div class="sheet-bg" @click.self="!busy && emit('cancel')">
    <div class="sheet tall" role="dialog" aria-label="Mulai shipment">
      <h2 style="font-size:18px">Mulai shipment? · P2H berangkat</h2>
      <p class="muted" style="margin:0 0 10px"><b style="color:var(--navy)">{{ s.nomor_do }}</b> · {{ s.customer }}<br />{{ s.lokasi_muat?.nama || 'Lokasi muat' }} → {{ s.lokasi_bongkar?.nama }}</p>
      <P2hPanel v-model:checks="checks" v-model:selfie="selfie" jenis="berangkat" :plat="s.kendaraan" :shipment-id="s.id_dsd" :tipe-opsi="s.tipe_p2h_opsi || []" :kapasitas="s.kapasitas_kl || undefined" :disabled="busy" />
      <p class="muted" style="margin:10px 0 0"><Icon name="pin" :size="14" /> Lokasi Anda dicatat saat shipment dimulai.</p>
      <p v-if="!ready" class="blocker muted" style="margin-top:12px"><Icon name="alert" :size="18" />Lengkapi daftar periksa P2H (tanpa butir X, segel sesuai) dan ambil selfie untuk memulai.</p>
      <p v-if="error" class="err">{{ error }}</p>
      <div style="margin-top:14px"><SlideConfirm :label="busy ? 'Memproses…' : 'Geser untuk mulai'" :disabled="busy || !ready" @confirm="ready && emit('confirm', { checks: { ...checks }, selfie })" /></div>
      <button class="btn ghost" style="margin-top:10px" :disabled="busy" @click="emit('cancel')">Batal</button>
    </div>
  </div>
</template>
