<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { licenseStatus, vehicleLegalStatus } from '../api/pod'
import { fmtDate, daysUntil } from '../utils/time'
import Icon from './Icon.vue'

/** Status kendaraan & dokumen (SIM, STNK, KIR, dst) dari TMS. Informasi saja — tidak memblokir alur. */
const props = defineProps({ tick: { type: Number, default: 0 }, alwaysOpen: Boolean, compact: Boolean, driver: String })
const lic = ref(null), veh = ref(null), loading = ref(true), open = ref(false), touched = ref(false)

async function load() {
  const [l, v] = await Promise.allSettled([licenseStatus(), vehicleLegalStatus()])
  lic.value = l.status === 'fulfilled' ? l.value : null
  veh.value = v.status === 'fulfilled' ? v.value : null
  loading.value = false
}
onMounted(load)
watch(() => props.tick, load)

const sev = (d) => (d?.is_expired ? 'bad' : d?.is_expiring_soon ? 'warn' : 'ok')
const rows = computed(() => {
  const out = []
  if (lic.value?.tms_reachable && lic.value.driver_found && lic.value.license_expiry) {
    out.push({ key: 'sim', name: 'SIM', no: lic.value.license_number, exp: lic.value.license_expiry, sev: sev(lic.value) })
  }
  if (veh.value?.tms_reachable && veh.value.fleet_found) {
    for (const [i, d] of (veh.value.docs || []).entries()) out.push({ key: 'd' + i, name: d.doc_type, no: d.doc_number, exp: d.expiry_date, sev: sev(d) })
  }
  return out
})
const known = computed(() => rows.value.length > 0)
const overall = computed(() => {
  if (!known.value) return 'unknown'
  return rows.value.some((r) => r.sev === 'bad') ? 'bad' : rows.value.some((r) => r.sev === 'warn') ? 'warn' : 'ok'
})
const plate = computed(() => veh.value?.plate_number || null)
const TITLE = computed(() => ({ ok: plate.value ? 'Siap bertugas' : 'Dokumen SIM berlaku', warn: 'Perlu perhatian', bad: 'Ada dokumen kedaluwarsa', unknown: 'Status dokumen belum tersedia' }))
const SUB = computed(() => {
  const p = plate.value ? `${plate.value} • Truk Tangki` : 'Belum ada kendaraan aktif'
  if (overall.value === 'unknown') return `${p} • Data dari TMS tidak terjangkau`
  const bad = rows.value.filter((r) => r.sev === 'bad').length, warn = rows.value.filter((r) => r.sev === 'warn').length
  return bad ? `${p} • ${bad} kedaluwarsa` : warn ? `${p} • ${warn} segera habis` : `${p} • Semua dokumen berlaku`
})
// Masalah dokumen langsung terbuka (kecuali sudah diketuk manual oleh pengguna).
const expanded = computed(() => props.alwaysOpen || (touched.value ? open.value : overall.value === 'bad' || overall.value === 'warn'))
// Hitung nilai berikutnya SEBELUM menandai 'touched', karena `expanded` bergantung pada keduanya.
const toggle = () => { if (props.alwaysOpen) return; const next = !expanded.value; touched.value = true; open.value = next }
const label = (r) => {
  const d = daysUntil(r.exp)
  if (r.sev === 'bad') return d === null ? 'Kedaluwarsa' : d === 0 ? 'Berakhir hari ini' : `Lewat ${Math.abs(d)} hari`
  return d === null ? 'Berlaku' : `Sisa ${d} hari`
}
const short = (r) => { const d = daysUntil(r.exp); return r.sev === 'bad' ? 'Habis' : r.sev === 'warn' ? `${d} hr` : 'OK' }
const ICON = { ok: 'check', warn: 'alert', bad: 'alert', unknown: 'eye' }
</script>

<template>
  <div v-if="loading" class="ready skel-ready" />
  <section v-else class="ready" :class="[overall, { open: expanded }]">
    <button class="rd-head" :class="{ static: alwaysOpen }" :aria-expanded="expanded" @click="toggle">
      <span class="rd-ic"><Icon :name="ICON[overall]" :size="22" /></span>
      <span class="rd-tx"><small v-if="compact" class="rd-cap">LEGALITAS{{ driver ? ' · ' + driver : '' }}</small><b>{{ TITLE[overall] }}</b><small>{{ SUB }}</small></span>
      <Icon v-if="known && !alwaysOpen" name="back" :size="18" class="rd-chev" />
    </button>
    <div v-if="compact && rows.length" class="rd-chips"><span v-for="r in rows" :key="r.key" :class="r.sev">{{ r.name }} <b>{{ short(r) }}</b></span></div>
    <div class="rd-body"><div class="rd-inner">
      <ul class="rd-list">
        <li v-for="r in rows" :key="r.key" :class="r.sev">
          <span class="nm">{{ r.name }}<small v-if="r.no">{{ r.no }}</small></span>
          <span class="ex">{{ fmtDate(r.exp) }}<em>{{ label(r) }}</em></span>
        </li>
      </ul>
    </div></div>
  </section>
</template>
