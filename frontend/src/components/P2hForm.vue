<script setup>
import { computed, ref, nextTick } from 'vue'
import Icon from './Icon.vue'
import { TIPE, template, evaluate, syncChecks } from '../utils/p2h'

/**
 * Formulir P2H lengkap sesuai template "Pemeriksaan & Perawatan Harian" PT Pro Energi.
 * Hasil per butir: √ baik · X tidak baik · O perlu diperiksa mekanik · – tidak ada. X/O wajib dicatat.
 * Mengubah objek `checks` langsung (v-model) dan menjaga tiga boolean lama tetap sinkron.
 */
const checks = defineModel({ type: Object, required: true })
const props = defineProps({ jenis: { type: String, default: 'berangkat' }, plat: String, odoAwal: Number, tipeOpsi: { type: Array, default: () => [] }, kapasitas: Number })
const emit = defineEmits(['close'])

const ev = computed(() => evaluate(checks.value))
const t = computed(() => template(checks.value.tipe_template))
const tipeList = computed(() => (props.tipeOpsi.length ? TIPE.filter((x) => props.tipeOpsi.includes(x.id)) : TIPE))
const open = ref(new Set([1]))
const pulang = computed(() => props.jenis === 'pulang')
const sections = computed(() => t.value ? [...t.value.body.map((s) => ({ ...s, kel: false })), ...t.value.kelengkapan.map((s) => ({ ...s, kel: true }))] : [])

const items = computed(() => checks.value.detail.items)
const get = (code) => items.value[code] || {}
function set(code, s) { const cur = get(code); items.value[code] = { s: cur.s === s ? undefined : s, c: cur.c || '' }; if (!items.value[code].s) delete items.value[code]; syncChecks(checks.value) }
function note(code, v) { items.value[code] = { ...get(code), c: v } }
const leaves = (sec) => sec.items.flatMap((it) => (it.sub?.length ? it.sub : [it]))
const cnt = (sec) => leaves(sec).filter((i) => get(i.code).s).length
function allOk(sec) { leaves(sec).forEach((i) => { if (!get(i.code).s) items.value[i.code] = { s: 'ok', c: '' } }); syncChecks(checks.value) }
// Cara cepat: semua butir yang belum diisi jadi √, driver tinggal mengubah yang bermasalah.
function allOkAll() { sections.value.forEach(allOk); open.value = new Set() }
// Satu ketukan = √ Baik. Pilihan lain (X / O / –) muncul lewat tombol "Ada masalah".
const more = ref(new Set())
const isMore = (code) => more.value.has(code) || ['x', 'o'].includes(get(code).s)
function toggleMore(code) { const m = new Set(more.value); m.has(code) ? m.delete(code) : m.add(code); more.value = m }
function pickRes(code, v) { set(code, v); if (!['x', 'o'].includes(v)) toggleMore(code) }

const toggle = (no) => { const o = new Set(open.value); o.has(no) ? o.delete(no) : o.add(no); open.value = o }
const num = (sec, it, j, sub) => sub != null ? `${sec.no}.${j}${String.fromCharCode(97 + sub)}` : `${sec.no}.${j}`

function pickTipe(id) {
  if (checks.value.tipe_template === id) return
  if (ev.value.answered && !confirm('Ganti tipe kendaraan akan menghapus jawaban yang sudah diisi. Lanjutkan?')) return
  checks.value.tipe_template = id; checks.value.detail.items = {}; checks.value.detail.identifikasi = [false, false, false]; syncChecks(checks.value)
  try { localStorage.setItem('pod_p2h_tipe:' + (props.plat || ''), id) } catch { /* abaikan */ }
}
async function gotoMissing() {
  const m = ev.value.missing[0] || ev.value.needNote[0]
  if (!m) return
  const sec = sections.value.find((s) => leaves(s).some((i) => i.code === m.code))
  if (sec) open.value = new Set([...open.value, sec.no])
  await nextTick(); document.querySelector(`[data-code="${m.code}"]`)?.scrollIntoView({ block: 'center', behavior: 'smooth' })
}
const odoErr = computed(() => checks.value.odometer !== '' && checks.value._odoMin && Number(checks.value.odometer) < checks.value._odoMin)
const RES = [['ok', '√', 'Baik'], ['x', 'X', 'Tidak baik'], ['o', 'O', 'Perlu diperiksa mekanik'], ['na', '–', 'Tidak ada']]
</script>

<template>
  <Teleport to="body">
    <div class="ph" role="dialog" :aria-label="`P2H ${jenis}`">
      <header class="ph-h">
        <button type="button" class="iconbtn" aria-label="Kembali" @click="emit('close')"><Icon name="back" /></button>
        <div><strong>P2H {{ pulang ? 'Pulang (In)' : 'Berangkat (Out)' }}</strong><small>{{ plat || 'Kendaraan' }}</small></div>
        <span class="ph-prog" :class="{ done: ev.complete }">{{ ev.answered }}/{{ ev.total || '—' }}</span>
      </header>

      <div class="ph-body">
        <div class="ph-card">
          <b>Tipe kendaraan</b>
          <small v-if="kapasitas" class="muted">Kendaraan {{ plat }} · tangki {{ kapasitas }} kl (data master){{ tipeList.length === 1 ? '' : tipeList.length > 1 ? ' — pilih salah satu' : '' }}</small>
          <div class="ph-tipe"><button v-for="x in tipeList" :key="x.id" type="button" :class="{ on: checks.tipe_template === x.id }" :data-test="'tipe-' + x.id" @click="pickTipe(x.id)">{{ x.label }}</button></div>
          <label class="ph-odo">Odometer {{ pulang ? 'akhir' : 'awal' }} (km)
            <input v-model="checks.odometer" type="number" inputmode="numeric" min="0" placeholder="mis. 123456" data-test="odometer" />
          </label>
          <small v-if="pulang && odoAwal" class="muted">Odometer awal: {{ odoAwal.toLocaleString('id-ID') }} km</small>
          <small v-if="odoErr" class="ph-err">Odometer akhir tidak boleh lebih kecil dari odometer awal.</small>
        </div>

        <p v-if="!t" class="muted ph-hint">Pilih tipe kendaraan untuk menampilkan daftar pemeriksaan.</p>

        <template v-if="t">
          <button v-if="ev.missing.length" type="button" class="ph-quick" data-test="p2h-allok" @click="allOkAll"><Icon name="check" :size="18" />Semua baik — tandai {{ ev.missing.length }} butir sekaligus<small>Lalu ubah hanya yang bermasalah</small></button>
          <p class="ph-legend">Ketuk lingkaran untuk <b>√ Baik</b>. Ada masalah? Ketuk <b>Ada masalah</b> → pilih <b>X</b> tidak baik, <b>O</b> perlu mekanik, atau <b>–</b> tidak ada. X dan O wajib diberi catatan.</p>
          <section v-for="sec in sections" :key="(sec.kel ? 'k' : 'b') + sec.no" class="ph-sec">
            <button type="button" class="ph-sh" :aria-expanded="open.has(sec.no)" @click="toggle(sec.no)">
              <span class="ph-no">{{ sec.no }}</span><span class="ph-st">{{ sec.title }}</span>
              <span class="ph-c" :class="{ ok: cnt(sec) === leaves(sec).length }">{{ cnt(sec) }}/{{ leaves(sec).length }}</span>
              <Icon name="chevrons" :size="16" class="ph-ch" :class="{ up: open.has(sec.no) }" />
            </button>
            <div v-if="open.has(sec.no)" class="ph-items">
              <button type="button" class="ph-all" @click="allOk(sec)"><Icon name="check" :size="16" />Tandai semua yang belum diisi √ Baik</button>
              <template v-for="(it, j) in sec.items" :key="it.code">
                <div v-if="it.sub?.length" class="ph-grp">{{ num(sec, it, j + 1) }} {{ it.label }}</div>
                <div v-for="(lf, k) in (it.sub?.length ? it.sub : [it])" :key="lf.code" class="pi" :class="{ bad: get(lf.code).s === 'x', warn: get(lf.code).s === 'o', sub: it.sub?.length }" :data-code="lf.code">
                  <div class="pi-l">
                    <button type="button" class="pi-tick" :class="get(lf.code).s || 'none'" :aria-label="`${lf.label}: tandai baik`" :aria-pressed="get(lf.code).s === 'ok'" @click="set(lf.code, 'ok')">{{ { ok: '√', x: 'X', o: 'O', na: '–' }[get(lf.code).s] || '' }}</button>
                    <span class="pi-t"><b class="pi-n">{{ it.sub?.length ? num(sec, it, j + 1, k) : num(sec, it, j + 1) }}</b> {{ lf.label }}<em v-if="sec.kel && lf.std"> · std {{ lf.std }}</em><i v-if="!sec.kel" class="pi-a">{{ lf.aksi }}</i></span>
                    <button type="button" class="pi-more" :aria-expanded="isMore(lf.code)" @click="toggleMore(lf.code)">Ada masalah</button>
                  </div>
                  <div v-if="isMore(lf.code)" class="pi-seg" role="radiogroup" :aria-label="lf.label">
                    <button v-for="[v, sym, lab] in RES" :key="v" type="button" role="radio" :aria-checked="get(lf.code).s === v" :class="[v, { on: get(lf.code).s === v }]" @click="pickRes(lf.code, v)"><b>{{ sym }}</b> {{ lab }}</button>
                  </div>
                  <input v-if="['x', 'o'].includes(get(lf.code).s)" class="pi-note" :class="{ req: !String(get(lf.code).c || '').trim() }" :value="get(lf.code).c" placeholder="Catatan wajib: apa masalahnya?" maxlength="300" @input="note(lf.code, $event.target.value)" />
                </div>
              </template>
            </div>
          </section>

          <section class="ph-card">
            <b>Identifikasi</b>
            <label v-for="(txt, i) in t.identifikasi" :key="i" class="check"><input v-model="checks.detail.identifikasi[i]" type="checkbox" /> {{ txt }}</label>
            <label class="check"><input v-model="checks.segel_sesuai" type="checkbox" /> Segel tangki sesuai</label>
            <textarea v-model="checks.detail.catatan" rows="2" maxlength="1000" placeholder="Catatan tambahan (opsional)" class="ph-ta" />
          </section>
        </template>
      </div>

      <footer class="ph-f">
        <p v-if="!ev.complete" class="ph-miss">
          <Icon name="alert" :size="16" />
          <span v-if="!t">Pilih tipe kendaraan.</span>
          <span v-else>Belum: {{ [ev.missing.length && `${ev.missing.length} butir`, ev.needNote.length && `${ev.needNote.length} catatan X/O`, !ev.odoOk && 'odometer', !ev.identOk && 'identifikasi', !checks.segel_sesuai && 'segel'].filter(Boolean).join(', ') }}</span>
          <button v-if="t && (ev.missing.length || ev.needNote.length)" type="button" class="ph-go" @click="gotoMissing">Ke yang belum</button>
        </p>
        <p v-else-if="ev.hasX" class="ph-miss bad"><Icon name="alert" :size="16" />Ada butir X (tidak baik): kendaraan belum bisa dinyatakan siap. Hubungi mekanik/admin.</p>
        <button type="button" class="btn orange" data-test="p2h-done" @click="emit('close')">{{ ev.complete ? 'Simpan P2H' : 'Simpan sementara' }}</button>
      </footer>
    </div>
  </Teleport>
</template>

<style scoped>
.ph { position: fixed; inset: 0; z-index: 80; background: var(--bg, #f3f6fc); display: flex; flex-direction: column; animation: up .25s ease }
.ph-h { display: flex; align-items: center; gap: 12px; padding: calc(10px + env(safe-area-inset-top)) 14px 10px; background: linear-gradient(135deg, #071333, #16306e); color: #fff }
.ph-h > div { flex: 1; display: grid } .ph-h small { opacity: .75 }
.ph-prog { background: rgba(255,255,255,.18); border-radius: 999px; padding: 4px 12px; font-weight: 800 } .ph-prog.done { background: #1fb86a }
.ph-body { flex: 1; min-height: 0; overflow-y: auto; padding: 12px 14px 20px; display: flex; flex-direction: column; gap: 10px }
.ph-body > * { flex: none }
.ph-card { background: #fff; border-radius: 18px; padding: 14px; display: grid; gap: 8px; box-shadow: 0 2px 10px rgba(7,19,51,.07) }
.ph-tipe { display: grid; gap: 6px } .ph-tipe button { border: 2px solid #d6def0; background: #fff; border-radius: 12px; padding: 10px; text-align: left; font-weight: 700; color: var(--navy, #071333) }
.ph-tipe button.on { border-color: #ff7a00; background: #fff4e8 }
.ph-odo { display: grid; gap: 4px; font-weight: 700 } .ph-odo input { border: 2px solid #d6def0; border-radius: 12px; padding: 12px; font-size: 18px }
.ph-err { color: #d94a2b; font-weight: 700 }
.ph-legend, .ph-hint { font-size: 13px; margin: 0; color: #55627f }
.ph-sec { background: #fff; border-radius: 18px; overflow: hidden; box-shadow: 0 2px 10px rgba(7,19,51,.07) }
.ph-sh { all: unset; box-sizing: border-box; width: 100%; display: flex; align-items: center; gap: 10px; padding: 14px; cursor: pointer }
.ph-no { width: 26px; height: 26px; border-radius: 8px; background: #071333; color: #fff; display: grid; place-items: center; font-size: 13px; font-weight: 800 }
.ph-st { flex: 1; font-weight: 800; color: #071333 } .ph-c { font-size: 13px; font-weight: 800; color: #ff7a00 } .ph-c.ok { color: #1fb86a }
.ph-ch { transform: rotate(90deg); transition: transform .2s } .ph-ch.up { transform: rotate(-90deg) }
.ph-items { padding: 0 12px 12px; display: grid; gap: 8px }
.ph-all { border: 0; background: #e9f9f0; color: #14804a; font-weight: 700; border-radius: 10px; padding: 8px; display: flex; gap: 6px; align-items: center; justify-content: center }
.ph-grp { font-weight: 800; font-size: 13px; color: #071333; margin-top: 4px }
.pi { border: 1px solid #e3e9f6; border-radius: 14px; padding: 10px; display: grid; gap: 8px } .pi.sub { margin-left: 8px }
.pi.bad { border-color: #d94a2b; background: #fff3f0 } .pi.warn { border-color: #ff9a2b; background: #fff8ec }
.pi-l { display: flex; gap: 8px; align-items: baseline } .pi-n { font-size: 12px; font-weight: 800; color: #7a88a8; min-width: 30px }
.pi-t { flex: 1; font-size: 14px } .pi-t em { color: #7a88a8; font-style: normal; font-size: 12px }
.pi-a { font-size: 11px; font-style: normal; font-weight: 800; color: #3b5bdb; background: #e8eeff; border-radius: 6px; padding: 2px 6px }
.ph-quick { border: 0; border-radius: 16px; padding: 14px; background: linear-gradient(135deg, #1fb86a, #14804a); color: #fff; font-weight: 800; font-size: 15px; display: grid; justify-items: center; gap: 2px; box-shadow: 0 4px 14px rgba(31,184,106,.35) }
.ph-quick small { font-weight: 500; opacity: .9 }
.pi { padding: 8px 10px; gap: 6px } .pi-l { align-items: center }
.pi-tick { flex: none; width: 40px; height: 40px; border-radius: 50%; border: 2px solid #c3cde6; background: #fff; font-size: 18px; font-weight: 800; color: #fff; padding: 0 }
.pi-tick.ok { background: #1fb86a; border-color: #1fb86a } .pi-tick.x { background: #d94a2b; border-color: #d94a2b } .pi-tick.o { background: #ff9a2b; border-color: #ff9a2b } .pi-tick.na { background: #7a88a8; border-color: #7a88a8 }
.pi-n { color: #7a88a8; font-size: 12px; min-width: 0 }
.pi-more { flex: none; border: 0; background: #eef2fb; color: #3b5bdb; font-size: 12px; font-weight: 700; border-radius: 8px; padding: 6px 8px }
.pi-seg { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px }
.pi-seg button b { font-size: 16px; margin-right: 4px }
.pi-seg button { border: 2px solid #d6def0; background: #fff; border-radius: 10px; min-height: 42px; font-size: 13px; font-weight: 700; color: #55627f }
.pi-seg button.on.ok { background: #1fb86a; border-color: #1fb86a; color: #fff } .pi-seg button.on.x { background: #d94a2b; border-color: #d94a2b; color: #fff }
.pi-seg button.on.o { background: #ff9a2b; border-color: #ff9a2b; color: #fff } .pi-seg button.on.na { background: #7a88a8; border-color: #7a88a8; color: #fff }
.pi-note { border: 2px solid #d6def0; border-radius: 10px; padding: 10px; font-size: 14px } .pi-note.req { border-color: #d94a2b }
.ph-ta { border: 2px solid #d6def0; border-radius: 12px; padding: 10px; font: inherit; width: 100%; box-sizing: border-box }
.ph-f { padding: 10px 14px calc(12px + env(safe-area-inset-bottom)); background: #fff; box-shadow: 0 -4px 16px rgba(7,19,51,.1); display: grid; gap: 8px }
.ph-miss { margin: 0; display: flex; gap: 6px; align-items: center; font-size: 13px; color: #b3571a; font-weight: 700 } .ph-miss.bad { color: #d94a2b }
.ph-go { margin-left: auto; border: 0; background: #071333; color: #fff; border-radius: 8px; padding: 6px 10px; font-weight: 700 }
</style>
