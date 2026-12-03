import { defineStore } from 'pinia'
import { listNotifications, markNotificationRead, markAllNotificationsRead } from '../api/pod'

export const useNotif = defineStore('notif', {
  state: () => ({ unread: 0, items: [], loading: false, error: '' }),
  actions: {
    /** Hanya jumlah belum dibaca (ringan: 1 baris). Gagal diam-diam — lonceng bukan fitur kritis. */
    async refreshCount() {
      try { this.unread = (await listNotifications({ per_page: 1 })).meta.unread_count ?? 0 } catch { /* offline: pertahankan angka lama */ }
    },
    async load() {
      this.loading = true; this.error = ''
      try {
        const r = await listNotifications({ per_page: 30 })
        this.items = r.data; this.unread = r.meta.unread_count ?? 0
      } catch (e) { this.error = e }
      finally { this.loading = false }
    },
    async read(n) {
      if (n.read_at) return
      n.read_at = new Date().toISOString(); this.unread = Math.max(0, this.unread - 1) // optimistis
      try { await markNotificationRead(n.id) } catch { n.read_at = null; this.unread++ }
    },
    async readAll() {
      const before = this.items.map((n) => n.read_at), prev = this.unread
      const now = new Date().toISOString()
      this.items.forEach((n) => (n.read_at ||= now)); this.unread = 0
      try { await markAllNotificationsRead() } catch { this.items.forEach((n, i) => (n.read_at = before[i])); this.unread = prev }
    },
    reset() { this.unread = 0; this.items = [] },
  },
})
