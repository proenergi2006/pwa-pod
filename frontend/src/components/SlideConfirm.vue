<script setup>
import { ref } from 'vue'
import Icon from './Icon.vue'
const props = defineProps({ label: String, disabled: Boolean })
const emit = defineEmits(['confirm'])
const track = ref(null), x = ref(0)
let startX = null, max = 0
function down(e) {
  if (props.disabled) return
  max = track.value.clientWidth - 62
  startX = e.clientX - x.value
  e.currentTarget.setPointerCapture(e.pointerId)
}
function move(e) { if (startX !== null) x.value = Math.min(max, Math.max(0, e.clientX - startX)) }
function up() {
  if (startX === null) return
  startX = null
  if (x.value >= max * 0.9) { navigator.vibrate?.(30); emit('confirm') }
  x.value = 0
}
</script>
<template>
  <div ref="track" class="slide" :class="{ disabled }">
    <div class="label" :style="{ opacity: 1 - Math.min(1, x / 140) }">{{ label }}</div>
    <div class="knob" :style="{ transform: `translateX(${x}px)` }"
      @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up"><Icon name="chevrons" :size="24" /></div>
  </div>
</template>
