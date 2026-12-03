<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '../stores/auth'
import { useNotif } from '../stores/notif'
import { me, uploadPhoto, enrollFace, removeFace } from '../api/pod'
import { errorMessage } from '../api/client'
import { assetUrl } from '../utils/geo'
import ReadinessCard from '../components/ReadinessCard.vue'
import BehaviorCard from '../components/BehaviorCard.vue'
import PhotoCropper from '../components/PhotoCropper.vue'
import Icon from '../components/Icon.vue'
import FaceScan from '../components/FaceScan.vue'

const build = __BUILD_ID__
const auth = useAuth(), notif = useNotif(), router = useRouter()
const sheet = ref(false), cropFile = ref(null), uploading = ref(false), msg = ref(''), msgOk = ref(false), checking = ref(false)
const faceSheet = ref(false), consent = ref(false), faceBusy = ref(false), faceKey = ref(0)
async function onEnroll(d) {
  faceBusy.value = true
  try {
    await enrollFace(d); auth.setDriver({ ...auth.driver, face_enrolled: true })
    faceSheet.value = false; msgOk.value = true; msg.value = 'Wajah berhasil didaftarkan. Sekarang bisa masuk dengan wajah.'
  } catch (e) { faceSheet.value = false; msgOk.value = false; msg.value = errorMessage(e) } finally { faceBusy.value = false }
}
function onEnrollFail(m) { faceSheet.value = false; msgOk.value = false; msg.value = m }
async function dropFace() {
  if (!confirm('Hapus data wajah? Anda tetap bisa masuk dengan PIN.')) return
  try { await removeFace(); auth.setDriver({ ...auth.driver, face_enrolled: false }); msgOk.value = true; msg.value = 'Data wajah dihapus.' } catch (e) { msgOk.value = false; msg.value = errorMessage(e) }
}
function startFace() { consent.value = false; faceKey.value++; faceSheet.value = true }
const camIn = ref(null), galIn = ref(null)
const photo = computed(() => assetUrl(auth.driver?.foto_url))
const initial = computed(() => (auth.driver?.nama || '?').trim().charAt(0).toUpperCase())

onMounted(async () => {
  notif.refreshCount()
  try { auth.setDriver(await me()) } catch { /* offline: pakai data tersimpan */ } // ambil data terbaru (foto/telepon bisa berubah dari admin)
})

function pick(e) {
  const f = e.target.files?.[0]; e.target.value = ''
  if (!f) return
  msg.value = ''; sheet.value = false; cropFile.value = f
}
async function onCropped(blob) {
  cropFile.value = null; uploading.value = true; msg.value = ''
  try {
    const fd = new FormData(); fd.append('photo', blob, 'profil.jpg')
    auth.setDriver(await uploadPhoto(fd))
    msgOk.value = true; msg.value = 'Foto profil diperbarui.'
    setTimeout(() => (msg.value = ''), 3500)
  } catch (e) { msgOk.value = false; msg.value = errorMessage(e) } finally { uploading.value = false }
}
async function checkUpdate() {
  checking.value = true
  try { const reg = await navigator.serviceWorker?.getRegistration(); await reg?.update() } catch { /* abaikan */ }
  location.reload()
}
async function out() { if (!confirm('Keluar dari aplikasi?')) return; await auth.logout(); router.replace({ name: 'login' }) }
</script>

<template>
  <div class="hero pf-hero">
    <div class="pf-ava">
      <div class="avatar lg"><img v-if="photo" :src="photo" alt="Foto profil" /><template v-else>{{ initial }}</template>
        <span v-if="uploading" class="pf-spin"><span class="spin light" /></span></div>
      <button class="pf-cam" aria-label="Ganti foto profil" :disabled="uploading" @click="sheet = true"><Icon name="camera" :size="18" /></button>
    </div>
    <strong class="pf-name">{{ auth.driver?.nama }}</strong>
    <div class="hello">Driver PT Pro Energi</div>
  </div>

  <p v-if="msg" :class="msgOk ? 'info' : 'err'" class="pf-msg">{{ msg }}</p>

  <div class="card pf-info">
    <div class="pf-row"><Icon name="user" :size="20" /><div><small>Nama</small><b>{{ auth.driver?.nama || '-' }}</b></div></div>
    <div class="pf-row"><Icon name="phone" :size="20" /><div><small>No. Telepon</small><b>{{ auth.driver?.no_telepon || '-' }}</b></div></div>
    <div class="pf-row"><Icon name="info" :size="20" /><div><small>Email</small><b :class="{ dim: !auth.driver?.email }">{{ auth.driver?.email || 'Belum diisi' }}</b></div></div>
    <p class="muted pf-note">Nama, telepon, dan email dikelola admin. Hubungi Tim Logistik/IT bila ada yang perlu diperbaiki.</p>
  </div>

  <h3 class="pf-sec">Keamanan</h3>
  <div class="card pf-info" data-test="face-card">
    <div class="pf-row"><Icon name="user" :size="20" /><div><small>Login dengan wajah</small><b>{{ auth.driver?.face_enrolled ? 'Aktif' : 'Belum didaftarkan' }}</b></div></div>
    <div style="display:flex;gap:8px;margin-top:8px">
      <button class="btn orange sm" data-test="face-enroll" @click="startFace">{{ auth.driver?.face_enrolled ? 'Daftarkan ulang' : 'Daftarkan wajah' }}</button>
      <button v-if="auth.driver?.face_enrolled" class="btn ghost sm" data-test="face-remove" @click="dropFace">Hapus</button>
    </div>
    <p class="muted pf-note">PIN tetap bisa dipakai kapan saja sebagai cadangan.</p>
  </div>

  <h3 class="pf-sec">Dokumen & kendaraan</h3>
  <ReadinessCard always-open />

  <h3 class="pf-sec">Statistik saya</h3>
  <div style="margin:0 16px"><BehaviorCard /></div>

  <h3 class="pf-sec">Lainnya</h3>
  <div class="card pf-list">
    <router-link to="/notifications" class="pf-link"><Icon name="bell" :size="20" /><span>Notifikasi</span><i v-if="notif.unread" class="nb2">{{ notif.unread > 9 ? '9+' : notif.unread }}</i><Icon name="chevrons" :size="16" class="go" /></router-link>
    <router-link to="/score" class="pf-link"><Icon name="chart" :size="20" /><span>Skor &amp; banding saya</span><Icon name="chevrons" :size="16" class="go" /></router-link>
    <router-link to="/history" class="pf-link"><Icon name="history" :size="20" /><span>Riwayat shipment</span><Icon name="chevrons" :size="16" class="go" /></router-link>
    <button class="pf-link" :disabled="checking" @click="checkUpdate"><Icon name="refresh" :size="20" :class="{ spinning: checking }" /><span>{{ checking ? 'Memeriksa…' : 'Periksa pembaruan aplikasi' }}</span><small>build {{ build }}</small></button>
  </div>

  <div style="padding:4px 16px 0"><button class="btn danger" @click="out"><Icon name="logout" :size="20" />Keluar</button>
    <p class="muted" style="text-align:center;margin-top:16px">Orca X Delivery · pilot</p></div>

  <div v-if="faceSheet" class="sheet-bg" @click.self="faceSheet = false">
    <div class="sheet tall" role="dialog" aria-label="Daftarkan wajah">
      <h2 style="font-size:18px;text-align:center">Daftarkan wajah</h2>
      <template v-if="!consent">
        <p class="muted" style="font-size:14px">Wajah Anda diolah <b>di HP ini</b> menjadi kode angka (bukan foto), lalu kode itu disimpan di server ProEnergi hanya untuk memverifikasi login Anda. Data tidak dibagikan ke pihak lain dan bisa dihapus kapan saja dari halaman ini.</p>
        <button class="btn orange" data-test="face-consent" @click="consent = true">Saya setuju, lanjutkan</button>
      </template>
      <FaceScan v-else :key="faceKey" :samples="3" @done="onEnroll" @fail="onEnrollFail" />
      <button class="btn ghost" :disabled="faceBusy" style="margin-top:8px" @click="faceSheet = false">Batal</button>
    </div>
  </div>

  <!-- pilihan sumber foto -->
  <div v-if="sheet" class="sheet-bg" @click.self="sheet = false">
    <div class="sheet" role="dialog" aria-label="Ganti foto profil">
      <h2 style="font-size:18px">Ganti foto profil</h2>
      <button class="pf-opt" @click="camIn.click()"><span class="o-ic"><Icon name="camera" :size="22" /></span><span><b>Ambil foto</b><small>Pakai kamera depan</small></span></button>
      <button class="pf-opt" @click="galIn.click()"><span class="o-ic"><Icon name="image" :size="22" /></span><span><b>Pilih dari galeri</b><small>Foto yang sudah ada di HP</small></span></button>
      <button class="btn ghost" style="margin-top:8px" @click="sheet = false">Batal</button>
    </div>
  </div>
  <input ref="camIn" type="file" accept="image/*" capture="user" hidden @change="pick" />
  <input ref="galIn" type="file" accept="image/*" hidden @change="pick" />
  <PhotoCropper v-if="cropFile" :file="cropFile" @done="onCropped" @cancel="cropFile = null" />
</template>
