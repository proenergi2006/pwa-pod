import { defineStore } from 'pinia'
import * as pod from '../api/pod'
import { tokenStore } from '../api/client'
import { useNotif } from './notif'
import { useDriveGuard } from '../composables/useDriveGuard'
import { useTracker } from './tracker'

export const useAuth = defineStore('auth', {
  state: () => ({ driver: JSON.parse(localStorage.getItem('pod_driver') || 'null') }),
  getters: { isLoggedIn: () => !!tokenStore.get() },
  actions: {
    async login(noTelepon, pin) {
      const { driver, token } = await pod.login(noTelepon, pin)
      tokenStore.set(token)
      this.driver = driver
      localStorage.setItem('pod_driver', JSON.stringify(driver))
    },
    async loginFace(noTelepon, descriptor) {
      const { driver, token } = await pod.faceLogin(noTelepon, descriptor)
      tokenStore.set(token)
      this.driver = driver
      localStorage.setItem('pod_driver', JSON.stringify(driver))
    },
    async logout() {
      try { await pod.logout() } catch { /* offline: tetap keluar lokal */ }
      this.clear()
    },
    setDriver(d) {
      this.driver = d
      localStorage.setItem('pod_driver', JSON.stringify(d))
    },
    clear() {
      tokenStore.clear()
      localStorage.removeItem('pod_driver')
      useNotif().reset()
      useDriveGuard().reset()
      useTracker().reset()
      localStorage.removeItem('pod_home_cache') // jangan bocorkan daftar shipment ke driver berikutnya di HP yang sama
      this.driver = null
    },
  },
})
