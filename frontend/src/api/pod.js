import { api } from './client'

export const login = (no_telepon, pin) =>
  api.post('/auth/login', { no_telepon, pin }).then((r) => r.data)
export const logout = () => api.post('/auth/logout')
export const me = () => api.get('/drivers/me').then((r) => r.data)

// Backend menjaga `status`/`progress` tetap 5 tahap untuk klien lama (Flutter). PWA memakai versi 6 tahap
// (termasuk mulai_bongkar) dari `status_detail` & `progress_lengkap`; dinormalkan di sini agar komponen lain tak perlu tahu.
const norm = (s) => ({ ...s, status: s.status_detail ?? s.status, progress: s.progress_lengkap ?? s.progress })
const normPage = (r) => ({ ...r, data: (r.data || []).map(norm) })
export const listShipments = (params = {}) =>
  api.get('/shipments', { params }).then((r) => normPage(r.data))
export const listHistory = (params = {}) =>
  api.get('/shipments/history', { params }).then((r) => normPage(r.data))
// Resource tunggal TIDAK dibungkus {data}, beda dengan koleksi (list) yang dibungkus.
export const getShipment = (id) => api.get(`/shipments/${id}`).then((r) => norm(r.data))

export const postTracking = (id, body) => api.post(`/shipments/${id}/tracking`, body)
export const postPretrip = (id, body) => api.post(`/shipments/${id}/pretrip-checklist`, body)
export const postNote = (id, catatan) => api.post(`/shipments/${id}/notes`, { catatan })
export const postRealization = (id, body) => api.post(`/shipments/${id}/realization`, body)
export const postException = (id, body) => api.post(`/shipments/${id}/exception`, body)
export const postSos = (body) => api.post('/sos', body)
export const postLocationPings = (id, points) =>
  api.post(`/shipments/${id}/location-pings`, { points })

export const postPhoto = (id, { blob, jenis_foto, latitude, longitude }) => {
  const fd = new FormData()
  fd.append('photo', blob, 'foto.jpg')
  fd.append('jenis_foto', jenis_foto)
  if (latitude != null) fd.append('latitude', latitude)
  if (longitude != null) fd.append('longitude', longitude)
  return api.post(`/shipments/${id}/photos`, fd, { timeout: 60000 })
}
export const deletePhoto = (id, photoId) => api.delete(`/shipments/${id}/photos/${photoId}`)

export const postSignature = (id, { blob, nama_penerima, jabatan_penerima, latitude, longitude }) => {
  const fd = new FormData()
  fd.append('signature', blob, 'ttd.png')
  fd.append('nama_penerima', nama_penerima)
  if (jabatan_penerima) fd.append('jabatan_penerima', jabatan_penerima)
  if (latitude != null) fd.append('latitude', latitude)
  if (longitude != null) fd.append('longitude', longitude)
  return api.post(`/shipments/${id}/signature`, fd, { timeout: 60000 })
}

export const listNotifications = (params = {}) => api.get('/drivers/me/notifications', { params }).then((r) => r.data)
export const markNotificationRead = (id) => api.post(`/drivers/me/notifications/${id}/read`).then((r) => r.data)
export const markAllNotificationsRead = () => api.post('/drivers/me/notifications/read-all').then((r) => r.data)

// Status dokumen (sumber: TMS lewat backend OSPOD). tms_reachable=false bila TMS tidak terjangkau.
export const licenseStatus = () => api.get('/drivers/me/license-status').then((r) => r.data)
export const vehicleLegalStatus = () => api.get('/drivers/me/vehicle-legal-status').then((r) => r.data)

// Skor penilaian & banding (data milik TMS, lewat backend OSPOD)
export const myScore = () => api.get('/drivers/me/score').then((r) => r.data)
export const appealEvent = (eventId, reason) => api.post(`/drivers/me/score/events/${eventId}/appeal`, { reason }).then((r) => r.data)

// Profil
export const uploadPhoto = (formData) => api.post('/drivers/me/photo', formData, { timeout: 60000 }).then((r) => r.data)
export const behaviorSummary = (params = {}) => api.get('/drivers/me/behavior-summary', { params }).then((r) => r.data)

// Login wajah: yang dikirim hanya embedding 128 angka. PIN tetap jalur cadangan.
export const faceLogin = (no_telepon, descriptor) => api.post('/auth/face-login', { ...(no_telepon ? { no_telepon } : {}), descriptor }).then((r) => r.data)
export const enrollFace = (descriptor) => api.post('/drivers/me/face', { descriptor }).then((r) => r.data)
export const removeFace = () => api.delete('/drivers/me/face').then((r) => r.data)
