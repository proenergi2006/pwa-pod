import '@fontsource-variable/plus-jakarta-sans'
import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { setUnauthorizedHandler } from './api/client'
import { useAuth } from './stores/auth'
import { startAutoFlush } from './offline/queue'
import './style.css'
import { registerSW } from 'virtual:pwa-register'

const app = createApp(App)
app.use(createPinia())
app.use(router)

setUnauthorizedHandler(() => {
  useAuth().clear()
  router.replace({ name: 'login' })
})

app.mount('#app')
startAutoFlush()

// Versi baru: aktif langsung dan halaman dimuat ulang otomatis (tidak perlu buka-tutup dua kali).
// Cek pembaruan tiap kali app kembali ke depan dan tiap 30 menit.
registerSW({
  immediate: true,
  onRegisteredSW(_url, reg) {
    if (!reg) return
    const check = () => reg.update().catch(() => {})
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && check())
    setInterval(check, 30 * 60 * 1000)
  },
})

// Efek riak sentuhan pada tombol (satu listener delegasi; animasinya murni CSS).
document.addEventListener('pointerdown', (e) => {
  const t = e.target.closest?.('.btn, .iconbtn:not(.bellbtn), .nav a')
  if (!t || t.disabled) return
  const r = t.getBoundingClientRect(), s = Math.max(r.width, r.height) * 2
  const el = document.createElement('span')
  el.className = 'ripple'
  el.style.cssText = `width:${s}px;height:${s}px;left:${e.clientX - r.left - s / 2}px;top:${e.clientY - r.top - s / 2}px`
  t.appendChild(el)
  el.addEventListener('animationend', () => el.remove())
})
