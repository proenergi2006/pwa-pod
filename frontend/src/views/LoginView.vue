<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '../stores/auth'
import { errorMessage } from '../api/client'
import Icon from '../components/Icon.vue'
import LoginScene from '../components/LoginScene.vue'
import FaceScan from '../components/FaceScan.vue'

const build = __BUILD_ID__
const version = __APP_VERSION__
const router = useRouter(), auth = useAuth()
const telp = ref(''), pin = ref(''), show = ref(false), busy = ref(false), error = ref(''), shake = ref(false), leaving = ref(false), ok = ref(false)
// Bintang hanya di tepi kiri (3-16%) / kanan (84-95%) agar tidak menimpa judul & logo.
const lastMethod = (() => { try { return localStorage.getItem('pod_login_method') } catch { return null } })()
const method = ref(null) // null = layar pilihan; 'pin' = form No. Telepon + PIN
const remember = (m) => { try { localStorage.setItem('pod_login_method', m) } catch { /* abaikan */ } }
function pickPin() { error.value = ''; method.value = 'pin' }
const scanning = ref(false), scanKey = ref(0)
const stars = Array.from({ length: 14 }, (_, i) => ({ l: i % 2 ? 3 + ((i * 13) % 14) : 84 + ((i * 11) % 12), t: (i * 23 + 5) % 30, d: ((i * 0.37) % 3).toFixed(2), s: 2 + (i % 3) }))

async function submit() {
  if (busy.value) return
  busy.value = true; error.value = ''
  try {
    await auth.login(telp.value.trim(), pin.value); remember('pin')
    ok.value = true; leaving.value = true // truk "tancap gas" sebelum pindah halaman
    await new Promise((r) => setTimeout(r, 750))
    router.replace({ name: 'home' })
  } catch (e) {
    error.value = errorMessage(e); shake.value = true; navigator.vibrate?.([40, 30, 40])
    setTimeout(() => (shake.value = false), 520)
  } finally { busy.value = false }
}

function openFace() {
  error.value = ''
  scanKey.value++; scanning.value = true
}
async function onFace(descriptor) {
  scanning.value = false; busy.value = true; error.value = ''
  try {
    await auth.loginFace(telp.value.trim() || null, descriptor); remember('face')
    ok.value = true; leaving.value = true
    await new Promise((r) => setTimeout(r, 750))
    router.replace({ name: 'home' })
  } catch (e) {
    error.value = errorMessage(e); shake.value = true; navigator.vibrate?.([40, 30, 40])
    setTimeout(() => (shake.value = false), 520)
  } finally { busy.value = false }
}
function onFaceFail(m) { scanning.value = false; error.value = m }
</script>

<template>
  <div class="login" :class="{ leaving }">
    <div class="blob b1" /><div class="blob b2" /><div class="blob b3" />
    <i v-for="(s, i) in stars" :key="i" class="star" :style="{ left: s.l + '%', top: s.t + '%', animationDelay: s.d + 's', width: s.s + 'px', height: s.s + 'px' }" />

    <div class="brand-lockup"><img class="brand" src="/icons/logo.png" alt="" width="44" height="44" /><span>Orca X <b>Delivery</b></span></div>
    <div class="login-top">
      
      <h1 class="sr-only">Orca X Delivery</h1>
      <p class="sub t1">{{ method === 'pin' ? 'Masuk dengan No. Telepon dan PIN' : 'Pilih cara masuk' }}</p>
    </div>

    <div v-if="method === null" class="card lcard" :class="{ shake }" data-test="login-choice">
      <button type="button" class="btn orange shine lbtn" :disabled="busy" data-test="face-login" @click="openFace">
        <span v-if="busy"><span class="spin light" />Memproses…</span><template v-else><Icon name="user" :size="22" />Masuk dengan Wajah</template>
      </button>
      <small v-if="lastMethod === 'face'" class="lhint">Terakhir dipakai</small>
      <button type="button" class="btn ghost lface" data-test="pin-login" @click="pickPin"><Icon name="lock" :size="20" />Masuk dengan PIN</button>
      <small v-if="lastMethod === 'pin'" class="lhint">Terakhir dipakai</small>
      <p v-if="error" class="err">{{ error }}</p>
    </div>

    <form v-else class="card lcard" :class="{ shake }" @submit.prevent="submit">
      <label class="lf" style="--d: .45s">No. Telepon
        <span class="field"><Icon name="phone" :size="20" /><input v-model="telp" inputmode="tel" autocomplete="username" placeholder="08xxxxxxxxxx" required /></span>
      </label>
      <label class="lf" style="--d: .55s">PIN
        <span class="field"><Icon name="lock" :size="20" />
          <input v-model="pin" :type="show ? 'text' : 'password'" inputmode="numeric" autocomplete="current-password" placeholder="••••••" required />
          <button type="button" class="eye" :aria-label="show ? 'Sembunyikan PIN' : 'Lihat PIN'" @click="show = !show"><Icon :name="show ? 'eyeoff' : 'eye'" :size="20" /></button>
        </span>
      </label>
      <p v-if="error" class="err">{{ error }}</p>
      <button class="btn orange shine lbtn" :class="{ okk: ok }" :disabled="busy" style="--d: .68s">
        <span v-if="ok" class="okmark"><Icon name="check" :size="22" /></span>
        <template v-else-if="busy"><span class="spin light" />Memproses…</template>
        <template v-else>Masuk</template>
      </button>
      <button type="button" class="btn ghost lface" :disabled="busy" data-test="back-choice" @click="method = null; error = ''">‹ Pilihan cara masuk lain</button>
    </form>
    <div v-if="scanning" class="sheet-bg" @click.self="scanning = false">
      <div class="sheet" role="dialog" aria-label="Masuk dengan wajah">
        <h2 style="font-size:18px;text-align:center">Masuk dengan Wajah</h2>
        <FaceScan :key="scanKey" @done="onFace" @fail="onFaceFail" />
        <p class="muted" style="font-size:13px;text-align:center;margin:0 0 8px">Belum pernah mendaftarkan wajah? Masuk dulu dengan PIN, lalu buka <b>Profil → Keamanan → Daftarkan wajah</b>.</p>
        <button class="btn ghost" @click="scanning = false; pickPin()">Batal, pakai PIN</button>
      </div>
    </div>
    <p class="sub build" :title="`Build ${build}`">Versi {{ version }} · Orca X Delivery</p>
    <LoginScene :go="leaving" />
  </div>
</template>

<style scoped>
.lface { margin-top: 10px; width: 100% }
.lhint { display: block; text-align: center; color: var(--muted, #6b7a99); font-size: 12px; margin-top: 4px }
</style>
