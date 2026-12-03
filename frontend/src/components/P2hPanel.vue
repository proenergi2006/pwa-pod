<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import SelfieCapture from './SelfieCapture.vue'
import P2hForm from './P2hForm.vue'
import Icon from './Icon.vue'
import { evaluate, syncChecks, draftKey, TIPE } from '../utils/p2h'

/**
 * P2H: daftar periksa lengkap (template Excel PT Pro Energi) + selfie. `checks` memuat tipe kendaraan, odometer
 * dan hasil per butir; tiga boolean lama (dokumen/segel/kendaraan) diturunkan darinya. Draf disimpan di HP
 * supaya tidak hilang bila aplikasi tertutup di tengah pengisian.
 */
const checks = defineModel('checks', { type: Object, required: true })
const selfie = defineModel('selfie', { type: Object, default: null })
const props = defineProps({
  jenis: { type: String, default: 'berangkat' }, disabled: Boolean,
  plat: String, shipmentId: [String, Number], odoAwal: Number, defaultTipe: String,
  tipeOpsi: { type: Array, default: () => [] }, kapasitas: Number,
})
const open = ref(false)
const ev = computed(() => evaluate(checks.value))
const key = computed(() => (props.shipmentId != null ? draftKey(props.shipmentId, props.jenis) : null))
const tipeLabel = computed(() => TIPE.find((t) => t.id === checks.value.tipe_template)?.label)

// Tipe diambil dari data kendaraan (kapasitas tangki di master proenergi). Bila hanya satu yang cocok, langsung dipilih.
const valid = (id) => !!id && (!props.tipeOpsi.length || props.tipeOpsi.includes(id))
onMounted(() => {
  const c = checks.value
  if (props.odoAwal) c._odoMin = props.odoAwal
  if (c._legacy || c.tipe_template) return
  const auto = props.tipeOpsi.length === 1 ? props.tipeOpsi[0] : null
  try {
    const d = key.value && JSON.parse(localStorage.getItem(key.value) || 'null')
    if (d?.tipe_template && valid(d.tipe_template)) { Object.assign(c, { tipe_template: d.tipe_template, odometer: d.odometer ?? '', segel_sesuai: !!d.segel_sesuai, detail: d.detail }); syncChecks(c); return }
    const mem = localStorage.getItem('pod_p2h_tipe:' + (props.plat || ''))
    c.tipe_template = [auto, props.defaultTipe, mem].find(valid) || null
  } catch { c.tipe_template = [auto, props.defaultTipe].find(valid) || null }
})
watch(() => checks.value, (c) => {
  if (!key.value || c._legacy || !c.tipe_template || props.disabled) return
  try { localStorage.setItem(key.value, JSON.stringify({ tipe_template: c.tipe_template, odometer: c.odometer, segel_sesuai: c.segel_sesuai, detail: c.detail })) } catch { /* abaikan */ }
}, { deep: true })
</script>

<template>
  <div class="p2h" :class="{ off: disabled }">
    <div class="p2h-sum" data-test="p2h-summary">
      <div class="p2h-sum-t">
        <Icon name="check" :size="18" />
        <div>
          <b>Daftar periksa P2H</b>
          <small v-if="checks._legacy">Sudah tersimpan (format lama)</small>
          <small v-else-if="!ev.t">Belum diisi · pilih tipe kendaraan &amp; isi odometer</small>
          <small v-else>{{ tipeLabel }} · {{ ev.answered }}/{{ ev.total }} butir{{ checks.odometer ? ' · ' + Number(checks.odometer).toLocaleString('id-ID') + ' km' : '' }}</small>
        </div>
        <span v-if="!checks._legacy" class="p2h-chip" :class="ev.complete ? (ev.hasX ? 'bad' : 'ok') : ''">{{ ev.complete ? (ev.hasX ? 'Ada X' : 'Lengkap') : 'Belum lengkap' }}</span>
      </div>
      <p v-if="ev.hasX" class="p2h-warn">Ada butir <b>X</b> (tidak baik): kendaraan belum bisa dinyatakan siap.</p>
      <p v-else-if="ev.hasO" class="p2h-warn o">Ada butir <b>O</b> yang perlu diperiksa mekanik.</p>
      <button v-if="!checks._legacy" type="button" class="btn orange sm" data-test="p2h-open" :disabled="disabled" @click="open = true">
        {{ ev.answered ? 'Lanjut / ubah daftar periksa' : 'Isi daftar periksa' }}
      </button>
    </div>
    <div class="p2h-selfie">
      <div class="p2h-h"><Icon name="camera" :size="18" /> Selfie P2H {{ jenis === 'pulang' ? 'pulang' : 'berangkat' }} <span class="req">wajib</span></div>
      <SelfieCapture v-model="selfie" :label="`Selfie P2H ${jenis}`" />
    </div>
    <P2hForm v-if="open" v-model="checks" :jenis="jenis" :plat="plat" :odo-awal="odoAwal" :tipe-opsi="tipeOpsi" :kapasitas="kapasitas" @close="open = false" />
  </div>
</template>

<style scoped>
.p2h-sum { background: #f4f7fe; border-radius: 16px; padding: 12px; display: grid; gap: 8px; margin-bottom: 10px }
.p2h-sum-t { display: flex; gap: 10px; align-items: center } .p2h-sum-t > div { flex: 1; display: grid }
.p2h-sum-t small { color: #55627f }
.p2h-chip { font-size: 12px; font-weight: 800; padding: 4px 10px; border-radius: 999px; background: #ffe9d1; color: #b3571a }
.p2h-chip.ok { background: #dff6ea; color: #14804a } .p2h-chip.bad { background: #ffe0da; color: #d94a2b }
.p2h-warn { margin: 0; font-size: 13px; color: #d94a2b } .p2h-warn.o { color: #b3571a }
</style>
