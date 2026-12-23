<script setup lang="ts">
import { ref } from 'vue'

/** The joystick under the thumb of someone who walks through the house: further from the middle is faster. */
const emit = defineEmits<{ steer: [x: number, y: number] }>()

/** Half the ring minus half the knob, in pixels. */
const REACH = 40
const knob = ref({ x: 0, y: 0 })
let finger: number | null = null

function move(e: PointerEvent): void {
  if (finger !== e.pointerId || !(e.currentTarget instanceof HTMLElement)) return
  const box = e.currentTarget.getBoundingClientRect()
  const [x, y] = [e.clientX - box.left - box.width / 2, e.clientY - box.top - box.height / 2]
  const far = Math.hypot(x, y)
  const k = Math.min(1, REACH / Math.max(far, 1))
  knob.value = { x: x * k, y: y * k }
  // A thumb that rests in the middle stands still.
  if (far < 6) emit('steer', 0, 0)
  else emit('steer', (x * k) / REACH, (-y * k) / REACH)
}
function press(e: PointerEvent): void {
  if (finger !== null || !(e.currentTarget instanceof HTMLElement)) return
  finger = e.pointerId
  e.currentTarget.setPointerCapture(e.pointerId)
  move(e)
}
function lift(e: PointerEvent): void {
  if (finger !== e.pointerId) return
  finger = null
  knob.value = { x: 0, y: 0 }
  emit('steer', 0, 0)
}
</script>

<template>
  <div
    class="stick"
    role="group"
    aria-label="Lopen"
    @pointerdown.prevent="press"
    @pointermove="move"
    @pointerup="lift"
    @pointercancel="lift"
    @lostpointercapture="lift"
    @contextmenu.prevent
  >
    <span
      class="knob"
      :style="{ transform: `translate(${knob.x}px, ${knob.y}px)` }"
    />
  </div>
</template>

<style scoped>
.stick {
  display: grid;
  flex: none;
  place-items: center;
  width: 132px;
  height: 132px;
  border: 1px solid var(--edge);
  border-radius: 50%;
  background: color-mix(in srgb, var(--glass) 55%, transparent);
  box-shadow: 0 6px 24px rgb(60 45 30 / 14%);
  touch-action: none;
  -webkit-touch-callout: none;
}

.knob {
  width: 52px;
  height: 52px;
  border-radius: 50%;
  background: var(--color-inverse-bg);
  opacity: 0.85;
}
</style>
