<script setup>
import { ref } from 'vue'
import { postSos } from '../api/pod'
import { getPosition } from '../utils/geo'
import { errorMessage } from '../api/client'

const open = ref(false), jenis = ref('mogok'), note = ref(''), busy = ref(false), msg = ref(''), ok = ref(false)
const OPTS = { kecelakaan: 'Kecelakaan', mogok: 'Kendaraan mogok', kesehatan: 'Kesehatan', keamanan: 'Keamanan', lainnya: 'Lainnya' }

async function send() {
  busy.value = true; msg.value = ''; ok.value = false
  const pos = await getPosition()
  if (!pos) { msg.value = 'Lokasi tidak tersedia. Aktifkan izin lokasi lalu coba lagi.'; busy.value = false; return }
  try {
    await postSos({ jenis: jenis.value, note: note.value || null, ...pos })
    ok.value = true; msg.value = 'SOS terkirim. Tim logistik akan menghubungi Anda.'
    note.value = ''
    setTimeout(() => { open.value = false; msg.value = '' }, 2500)
  } catch (e) { msg.value = errorMessage(e) } finally { busy.value = false }
}
</script>
<template>
  <button class="sos" @click="open = true" aria-label="Tombol darurat SOS">SOS</button>
  <div v-if="open" class="sheet-bg sos-bg" @click.self="open = false">
    <div class="sheet">
      <h2 style="color:var(--red);font-size:18px">Kirim SOS darurat</h2>
      <p class="muted">Lokasi Anda akan dikirim ke tim logistik.</p>
      <label>Jenis</label>
      <select v-model="jenis"><option v-for="(l, k) in OPTS" :key="k" :value="k">{{ l }}</option></select>
      <label>Catatan (opsional)</label>
      <textarea v-model="note" rows="2" maxlength="1000" />
      <p v-if="msg" :class="ok ? 'info' : 'err'">{{ msg }}</p>
      <div class="row" style="margin-top:14px">
        <button class="btn ghost" @click="open = false">Batal</button>
        <button class="btn danger" :disabled="busy" @click="send">{{ busy ? 'Mengirim…' : 'Kirim SOS' }}</button>
      </div>
    </div>
  </div>
</template>
