<script setup>
// Adegan jalan: kota bergulir, marka jalan bergerak, truk tanker bergoyang & roda berputar.
defineProps({ go: Boolean })
const B = [[0,70,22],[26,48,18],[48,82,26],[78,56,20],[102,92,24],[130,60,28],[162,78,20],[186,44,24],[214,88,22],[240,64,26],[270,100,24],[298,58,20],[322,76,28],[354,50,22],[380,90,24],[408,62,26],[438,80,22],[464,54,16]]
</script>
<template>
  <svg class="scene" :class="{ go }" viewBox="0 0 480 170" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
    <defs>
      <linearGradient id="tank" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffb27a"/><stop offset="1" stop-color="#f08007"/></linearGradient>
      <linearGradient id="beam" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffe9a8" stop-opacity=".75"/><stop offset="1" stop-color="#ffe9a8" stop-opacity="0"/></linearGradient>
    </defs>
    <g class="sky"><!-- dua salinan agar gulir mulus -->
      <g fill="rgba(255,255,255,.07)"><rect v-for="(b, i) in B" :key="'a'+i" :x="b[0]" :y="150 - b[1]" :width="b[2]" :height="b[1]" rx="2"/></g>
      <g fill="rgba(255,255,255,.07)" transform="translate(480 0)"><rect v-for="(b, i) in B" :key="'b'+i" :x="b[0]" :y="150 - b[1]" :width="b[2]" :height="b[1]" rx="2"/></g>
      <g fill="rgba(255,200,120,.35)"><rect v-for="n in 16" :key="'w'+n" :x="(n * 59) % 470 + 6" :y="150 - 18 - (n * 17) % 60" width="3" height="3" :class="'win w' + (n % 4)"/></g>
    </g>
    <rect x="0" y="146" width="480" height="30" fill="#06143a"/>
    <line class="lane" x1="0" y1="158" x2="480" y2="158" stroke="rgba(255,255,255,.55)" stroke-width="2.5" stroke-dasharray="16 12"/>
    <g class="truck-go"><g class="truck-bob">
      <ellipse cx="108" cy="146" rx="78" ry="4" fill="rgba(0,0,0,.35)"/>
      <polygon class="beam" points="176,124 300,100 300,150" fill="url(#beam)"/>
      <circle class="puff p1" cx="150" cy="104" r="4"/><circle class="puff p2" cx="150" cy="104" r="3"/><circle class="puff p3" cx="150" cy="104" r="5"/>
      <rect x="36" y="128" width="142" height="6" rx="2" fill="#071333"/>
      <rect x="40" y="94" width="98" height="34" rx="17" fill="url(#tank)"/>
      <rect x="40" y="108" width="98" height="6" fill="#fff" opacity=".9"/>
      <rect x="40" y="114" width="98" height="3" fill="#e5383b"/>
      <path d="M140 104h18l14 13v13h-32z" fill="#0a2c86"/><path d="M149 108h8l8 9h-16z" fill="#bcd0ff"/>
      <circle cx="173" cy="123" r="3" fill="#ffe08a" class="lamp"/>
      <g v-for="x in [64, 110, 160]" :key="x" :transform="`translate(${x} 136)`"><circle r="10" fill="#0e1424"/><g class="wheel"><circle r="5.2" fill="#cbd5e1"/><path d="M0 -4.4V4.4M-4.4 0H4.4" stroke="#475569" stroke-width="1.6"/></g></g>
    </g></g>
  </svg>
</template>
