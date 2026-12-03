import { ref, onMounted, onBeforeUnmount } from 'vue'

/**
 * Tarik-untuk-refresh sentuh (mobile). Aktif hanya saat halaman di paling atas dan gerakan dominan vertikal.
 * Pull-to-refresh bawaan browser dimatikan lewat CSS (overscroll-behavior) agar tidak memuat ulang seluruh app.
 */
export function usePullToRefresh(onRefresh, { threshold = 70, max = 110 } = {}) {
  const pull = ref(0), refreshing = ref(false), armed = ref(false)
  let startY = null, startX = 0, active = false
  const atTop = () => (document.scrollingElement?.scrollTop ?? window.scrollY) <= 0

  function start(e) {
    if (refreshing.value || e.touches.length !== 1 || !atTop()) return
    startY = e.touches[0].clientY; startX = e.touches[0].clientX; active = false
  }
  function move(e) {
    if (startY === null) return
    const dy = e.touches[0].clientY - startY, dx = e.touches[0].clientX - startX
    if (!active) {
      if (dy > 10 && dy > Math.abs(dx) * 1.5 && atTop()) active = true
      else if (dy < 0 || Math.abs(dx) > 14) { startY = null; return }
      else return
    }
    pull.value = Math.min(max, dy * 0.5) // diredam supaya terasa "berat"
    const was = armed.value
    armed.value = pull.value >= threshold
    if (armed.value && !was) navigator.vibrate?.(12)
    if (e.cancelable) e.preventDefault()
  }
  async function end() {
    if (startY === null) return
    const wasActive = active
    startY = null; active = false
    if (wasActive && armed.value) {
      refreshing.value = true; pull.value = 56; armed.value = false
      try { await onRefresh() } finally { refreshing.value = false; pull.value = 0 }
    } else { pull.value = 0; armed.value = false }
  }

  onMounted(() => {
    document.addEventListener('touchstart', start, { passive: true })
    document.addEventListener('touchmove', move, { passive: false })
    document.addEventListener('touchend', end)
    document.addEventListener('touchcancel', end)
  })
  onBeforeUnmount(() => {
    document.removeEventListener('touchstart', start); document.removeEventListener('touchmove', move)
    document.removeEventListener('touchend', end); document.removeEventListener('touchcancel', end)
  })
  return { pull, refreshing, armed }
}
