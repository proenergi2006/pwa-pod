<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { myScore, appealEvent } from '../api/pod'
import { errorMessage } from '../api/client'
import { fmtDate } from '../utils/time'
import Icon from '../components/Icon.vue'

/** Skor penilaian driver ini sendiri (dari TMS) + pengajuan banding atas event yang dianggap keliru. */
const router = useRouter()
const loading = ref(true), reachable = ref(true), data = ref(null), error = ref('')
const sheet = ref(null), reason = ref(''), sending = ref(false), sendErr = ref(''), toast = ref('')

const TYPE = {
  speeding: 'Ngebut', harsh_braking: 'Rem mendadak', harsh_acceleration: 'Gas mendadak', harsh_cornering: 'Belok tajam', insufficient_rest: 'Istirahat kurang',
  long_stop: 'Berhenti lama', p2h_berangkat_missing: 'P2H berangkat tidak diisi', p2h_pulang_missing: 'P2H pulang tidak diisi', pod_incomplete: 'POD tidak lengkap',
  late_delivery: 'Terlambat tiba', route_deviation: 'Menyimpang dari rute', dms_fatigue_l1: 'Mengantuk', dms_fatigue_l2: 'Mengantuk (berat)', dms_phone: 'Pakai HP saat jalan',
  dms_distraction: 'Pengemudi terdistraksi', dms_smoking: 'Merokok', dms_seatbelt: 'Tanpa sabuk pengaman', camera_blocked: 'Kamera ditutup', adas_forward_collision: 'Potensi tabrakan depan', adas_lane_departure: 'Keluar jalur',
}
const CAT = { safety: 'Keselamatan', behavior: 'Perilaku', sop: 'Kepatuhan SOP', efficiency: 'Efisiensi' }
const STATUS = { NEW: ['Menunggu review', 'warn'], VALID: ['Dihitung', 'bad'], FALSE_ALARM: ['Dibatalkan', 'ok'], EXCLUDED: ['Dikecualikan', 'ok'] }
const APPEAL = { PENDING: 'Banding diproses', ACCEPTED: 'Banding diterima', REJECTED: 'Banding ditolak' }
const GRADE_TONE = { A: 'ok', B: 'ok', C: 'warn', D: 'bad', E: 'bad' }

const cur = computed(() => data.value?.current ?? null)
const cats = computed(() => Object.entries(cur.value?.scores ?? {}).filter(([, v]) => v !== null && v !== undefined))
const label = (t) => TYPE[t] ?? t
const num = (v) => (v == null ? '—' : Number(v).toLocaleString('id-ID', { maximumFractionDigits: 1 }))

async function load() {
  loading.value = true; error.value = ''
  try {
    const r = await myScore()
    reachable.value = r.tms_reachable
    data.value = r.data
  } catch (e) { error.value = errorMessage(e) } finally { loading.value = false }
}
function openAppeal(ev) { sheet.value = ev; reason.value = ''; sendErr.value = '' }
async function sendAppeal() {
  sending.value = true; sendErr.value = ''
  try {
    await appealEvent(sheet.value.id, reason.value.trim())
    sheet.value = null; toast.value = 'Banding terkirim. Tim logistik akan memeriksanya.'
    setTimeout(() => (toast.value = ''), 4000)
    await load()
  } catch (e) { sendErr.value = errorMessage(e) } finally { sending.value = false }
}
onMounted(load)
</script>

<template>
  <div class="topbar">
    <button class="iconbtn" aria-label="Kembali" @click="router.back()"><Icon name="back" /></button>
    <div class="tt"><small>Penilaian driver</small><strong>Skor &amp; banding saya</strong></div>
  </div>

  <div class="page">
    <p v-if="error" class="err">{{ error }}</p>
    <template v-if="loading"><div class="skel" style="height:150px;margin-bottom:12px" /><div class="skel" style="height:90px" /></template>

    <div v-else-if="!reachable" class="empty">
      <div class="ic"><Icon name="alert" :size="34" /></div>
      <strong style="color:var(--navy)">Skor belum bisa dimuat</strong>
      <p class="muted">Server penilaian sedang tidak terjangkau. Coba lagi nanti.</p>
      <button class="btn sm" @click="load">Coba lagi</button>
    </div>

    <template v-else-if="data">
      <div v-if="cur" class="card" style="padding:16px;margin-bottom:12px">
        <div style="display:flex;align-items:center;gap:16px">
          <div class="sc-grade" :class="GRADE_TONE[cur.grade] || ''">{{ cur.grade ?? '–' }}</div>
          <div style="flex:1">
            <div class="muted" style="font-size:12px">Skor bulan ini ({{ data.period }}) <span v-if="cur.status === 'PROVISIONAL'">· sementara</span></div>
            <div style="font-size:32px;font-weight:800;color:var(--navy);line-height:1.1">{{ num(cur.final_score) }}</div>
            <div class="muted" style="font-size:12px">{{ cur.trips }} trip · {{ num(cur.km) }} km · {{ cur.event_count }} kejadian</div>
          </div>
        </div>
        <div v-if="cats.length" style="margin-top:14px;display:grid;gap:8px">
          <div v-for="[k, v] in cats" :key="k">
            <div style="display:flex;justify-content:space-between;font-size:13px"><span>{{ CAT[k] ?? k }}</span><b>{{ num(v) }}</b></div>
            <div class="sc-bar"><i :style="{ width: Math.max(0, Math.min(100, v)) + '%' }" :class="v >= 80 ? 'ok' : v >= 60 ? 'warn' : 'bad'" /></div>
          </div>
        </div>
        <div v-if="data.trend?.length > 1" class="muted" style="margin-top:12px;font-size:12px">
          Tren: <span v-for="m in data.trend" :key="m.period" style="margin-right:10px">{{ m.period.slice(5) }}: <b>{{ num(m.final_score) }}</b></span>
        </div>
      </div>
      <div v-else class="card" style="padding:16px;margin-bottom:12px"><p class="muted" style="margin:0">Belum ada skor untuk bulan ini. Skor muncul setelah ada trip yang selesai.</p></div>

      <h3 class="pf-sec" style="margin:8px 0">Kejadian yang memengaruhi skor</h3>
      <p class="muted" style="font-size:12px;margin:0 0 8px">Merasa ada yang keliru (mis. GPS meloncat)? Ajukan banding maksimal {{ data.appeal_window_days }} hari setelah kejadian.</p>

      <div v-if="!data.events.length" class="empty"><p class="muted">Tidak ada kejadian. Pertahankan!</p></div>
      <article v-for="ev in data.events" :key="ev.id" class="card sc-ev">
        <div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start">
          <div><b>{{ label(ev.type) }}</b><div class="muted" style="font-size:12px">{{ ev.no_spj }} · {{ fmtDate(ev.occurred_at) }}</div></div>
          <span class="sc-chip" :class="STATUS[ev.review_status]?.[1]">{{ STATUS[ev.review_status]?.[0] ?? ev.review_status }}</span>
        </div>
        <div v-if="ev.appeal" class="muted" style="font-size:12px;margin-top:6px">
          {{ APPEAL[ev.appeal.status] }}<span v-if="ev.appeal.decision_note"> — “{{ ev.appeal.decision_note }}”</span>
        </div>
        <button v-else-if="ev.can_appeal" class="btn sm ghost" style="margin-top:8px" @click="openAppeal(ev)">Ajukan banding</button>
      </article>
    </template>

  </div>

  <div v-if="sheet" class="sheet-bg" @click.self="sheet = null">
    <div class="sheet" role="dialog" aria-label="Ajukan banding">
      <h3 style="margin:0 0 4px">Ajukan banding</h3>
      <p class="muted" style="margin:0 0 10px">{{ label(sheet.type) }} · {{ sheet.no_spj }}</p>
      <textarea v-model="reason" rows="4" maxlength="1000" placeholder="Jelaskan kenapa kejadian ini keliru (min. 10 karakter)" style="width:100%;border:1px solid var(--line,#d7dde8);border-radius:10px;padding:10px;font:inherit" />
      <p v-if="sendErr" class="err">{{ sendErr }}</p>
      <div style="display:flex;gap:8px;margin-top:12px">
        <button class="btn ghost" @click="sheet = null">Batal</button>
        <button class="btn" :disabled="sending || reason.trim().length < 10" @click="sendAppeal">{{ sending ? 'Mengirim…' : 'Kirim banding' }}</button>
      </div>
    </div>
  </div>
  <div v-if="toast" class="sc-toast">{{ toast }}</div>
</template>

<style scoped>
.sc-grade { width: 64px; height: 64px; border-radius: 18px; display: grid; place-items: center; font-size: 34px; font-weight: 800; color: #fff; background: #94a3b8 }
.sc-grade.ok { background: #16a34a } .sc-grade.warn { background: #d97706 } .sc-grade.bad { background: #d94a2b }
.sc-bar { height: 6px; border-radius: 4px; background: #e8edf5; overflow: hidden; margin-top: 3px }
.sc-bar i { display: block; height: 100%; border-radius: 4px } .sc-bar i.ok { background: #16a34a } .sc-bar i.warn { background: #d97706 } .sc-bar i.bad { background: #d94a2b }
.sc-ev { padding: 12px 14px; margin-bottom: 8px }
.sc-chip { font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 999px; background: #eef2fb; color: #334155; white-space: nowrap }
.sc-chip.ok { background: #dcfce7; color: #166534 } .sc-chip.warn { background: #fef3c7; color: #92400e } .sc-chip.bad { background: #fee2e2; color: #991b1b }
.sc-toast { position: fixed; left: 16px; right: 16px; bottom: 90px; background: #071333; color: #fff; padding: 12px 14px; border-radius: 12px; text-align: center; font-size: 14px; z-index: 50 }
</style>
