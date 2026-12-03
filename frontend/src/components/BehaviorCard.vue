<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { behaviorSummary } from '../api/pod'
import { fmtDate } from '../utils/time'
import Icon from './Icon.vue'

/** Statistik perilaku mengemudi driver ini sendiri, dibanding periode sebelumnya. Sumber: jejak GPS saat shipment berjalan. */
const mode = ref(0) // 0 = bulan ini, -1 = bulan lalu
const data = ref(null), loading = ref(true), error = ref('')
const pad = (n) => String(n).padStart(2, '0')
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
function range(off) {
  const n = new Date(), from = new Date(n.getFullYear(), n.getMonth() + off, 1), to = new Date(n.getFullYear(), n.getMonth() + off + 1, 0)
  return { date_from: iso(from), date_to: iso(to), label: from.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }) }
}
const current = computed(() => range(mode.value))
async function load() {
  loading.value = true; error.value = ''
  try { const r = range(mode.value); data.value = await behaviorSummary({ date_from: r.date_from, date_to: r.date_to }) }
  catch { error.value = 'Statistik belum bisa dimuat.' }
  finally { loading.value = false }
}
onMounted(load); watch(mode, load)

const dur = (m) => { m = Math.round(m || 0); const h = Math.floor(m / 60), r = m % 60; return h ? (r ? `${h} j ${r} mnt` : `${h} j`) : `${r} mnt` }
// risk: nilai lebih kecil = lebih baik (insiden). neutral: hanya informasi.
const SAFETY = [
  { k: 'excessive_stop_count', label: 'Berhenti berlebihan', icon: 'alert' },
  { k: 'harsh_driving_event_count', label: 'Rem/gas mendadak', icon: 'alert' },
  { k: 'speeding_episode_count', label: 'Ngebut', icon: 'alert' },
  { k: 'insufficient_rest_shift_count', label: 'Istirahat kurang', icon: 'alert' },
  { k: 'night_driving_shipment_count', label: 'Mengemudi jam rawan kantuk', icon: 'alert' },
]
function trend(k, risk = true, fmt = (n) => n) {
  const cur = data.value?.[k] ?? 0, prev = data.value?.previous_period?.[k] ?? 0, d = cur - prev
  if (d === 0) return { text: cur === 0 && prev === 0 ? '—' : 'Sama', cls: 'same' }
  const up = d > 0
  return { text: `${up ? '▲' : '▼'} ${fmt(Math.abs(d))}`, cls: !risk ? 'same' : up ? 'worse' : 'better' }
}
const incidents = computed(() => SAFETY.reduce((a, s) => a + (data.value?.[s.k] ?? 0), 0))
const hasData = computed(() => (data.value?.total_shipments ?? 0) > 0)
const prevLabel = computed(() => { const p = data.value?.previous_period?.period; return p ? `${fmtDate(p.from)} – ${fmtDate(p.to)}` : '' })
</script>

<template>
  <section class="bh card">
    <div class="seg" role="tablist"><button :class="{ on: mode === 0 }" role="tab" @click="mode = 0">Bulan ini</button><button :class="{ on: mode === -1 }" role="tab" @click="mode = -1">Bulan lalu</button></div>
    <p class="muted" style="margin:10px 0 12px;text-align:center">{{ current.label }}</p>
    <div v-if="loading && !data" class="skel" style="margin:0;height:150px" />
    <p v-else-if="error" class="err">{{ error }}</p>
    <template v-else-if="data">
      <div class="bh-top">
        <div class="bh-tile"><Icon name="truck" :size="20" /><b>{{ data.total_shipments }}</b><span>Pengiriman</span><em :class="trend('total_shipments', false).cls">{{ trend('total_shipments', false).text }}</em></div>
        <div class="bh-tile"><Icon name="history" :size="20" /><b>{{ dur(data.total_driving_minutes) }}</b><span>Total mengemudi</span><em :class="trend('total_driving_minutes', false, dur).cls">{{ trend('total_driving_minutes', false, dur).text }}</em></div>
      </div>
      <p v-if="!hasData" class="muted" style="text-align:center;margin:14px 0 4px">Belum ada data perjalanan pada periode ini.</p>
      <template v-else>
        <div class="bh-sum" :class="incidents ? 'warn' : 'ok'"><Icon :name="incidents ? 'alert' : 'check'" :size="20" />{{ incidents ? `${incidents} catatan keselamatan pada periode ini` : 'Tidak ada catatan keselamatan. Pertahankan!' }}</div>
        <ul class="bh-list">
          <li v-for="s in SAFETY" :key="s.k"><span class="l">{{ s.label }}</span><b>{{ data[s.k] }}</b><em :class="trend(s.k).cls">{{ trend(s.k).text }}</em></li>
        </ul>
        <p class="muted" style="margin:10px 0 0;font-size:12px">▲/▼ dibanding {{ prevLabel }}. Turun = lebih baik.</p>
      </template>
    </template>
  </section>
</template>
