import axios from 'axios'

const TOKEN_KEY = 'pod_token'

export const tokenStore = {
  get: () => localStorage.getItem(TOKEN_KEY),
  set: (t) => localStorage.setItem(TOKEN_KEY, t),
  clear: () => localStorage.removeItem(TOKEN_KEY),
}

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL,
  timeout: 20000,
  headers: { Accept: 'application/json' },
})

api.interceptors.request.use((cfg) => {
  const t = tokenStore.get()
  if (t) cfg.headers.Authorization = `Bearer ${t}`
  return cfg
})

let onUnauthorized = () => {}
export const setUnauthorizedHandler = (fn) => (onUnauthorized = fn)

api.interceptors.response.use(
  (r) => r,
  (err) => {
    if (err.response?.status === 401) onUnauthorized()
    return Promise.reject(err)
  },
)

/** Pesan error ramah dari respons Laravel (422 validation / 423 lock / dll). */
export function errorMessage(err) {
  if (err.response?.status === 429) {
    const s = Number(err.response.headers?.['retry-after']) || 60
    return `Terlalu banyak percobaan. Tunggu ${s} detik lalu coba lagi.`
  }
  const d = err.response?.data
  if (d?.errors) return Object.values(d.errors).flat()[0]
  if (d?.message) return d.message
  if (err.isAxiosError && !err.response) return 'Tidak ada koneksi ke server.'
  return `Terjadi kesalahan${err.response ? ` (kode ${err.response.status})` : ''}.`
}

/** true bila gagal karena jaringan (bukan ditolak server) -> layak diantrekan. */
export const isNetworkError = (err) => err.isAxiosError === true && !err.response
