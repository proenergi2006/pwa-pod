<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
const props = defineProps({ value: { type: Number, default: 0 }, duration: { type: Number, default: 800 } })
const shown = ref(0)
let raf = 0
function run(to) {
  cancelAnimationFrame(raf)
  const from = shown.value, t0 = performance.now()
  const step = (t) => {
    const k = Math.min(1, (t - t0) / props.duration), e = 1 - Math.pow(1 - k, 3) // easeOutCubic
    shown.value = Math.round(from + (to - from) * e)
    if (k < 1) raf = requestAnimationFrame(step)
  }
  raf = requestAnimationFrame(step)
}
onMounted(() => run(props.value))
watch(() => props.value, run)
onBeforeUnmount(() => cancelAnimationFrame(raf))
</script>
<template><span>{{ shown }}</span></template>
