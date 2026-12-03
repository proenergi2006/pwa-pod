<script setup>
// Konfeti ringan murni CSS (28 elemen), muncul sekali saat shipment selesai.
const COLORS = ['#f08007', '#ffb27a', '#e5383b', '#0a2c86', '#04247a', '#12a150']
const bits = Array.from({ length: 28 }, (_, i) => ({
  left: Math.round(Math.random() * 100), delay: (Math.random() * 0.5).toFixed(2), dur: (1.6 + Math.random() * 1.4).toFixed(2),
  rot: Math.round(Math.random() * 360), drift: Math.round((Math.random() - 0.5) * 120), color: COLORS[i % COLORS.length], w: 6 + Math.round(Math.random() * 6),
}))
</script>
<template>
  <div class="confetti" aria-hidden="true">
    <i v-for="(b, i) in bits" :key="i" :style="{ left: b.left + '%', background: b.color, width: b.w + 'px', height: b.w * 1.6 + 'px', animationDelay: b.delay + 's', animationDuration: b.dur + 's', '--r': b.rot + 'deg', '--dx': b.drift + 'px' }" />
  </div>
</template>
