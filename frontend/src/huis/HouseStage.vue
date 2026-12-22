<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, useTemplateRef, watch } from 'vue'

import { roomSize } from './model/rooms'
import type { HouseModel, Room } from './model/schema'
import RoomList from './RoomList.vue'
import type { HouseScene, Label } from './scene/HouseScene'

/**
 * The 3D house with its controls. Vue owns the buttons and texts; the scene is plain Three.js and stays outside
 * Vue's reactivity. Labels are moved directly in the DOM, once per drawn frame.
 */
const props = defineProps<{ model: HouseModel; example?: boolean }>()

const stage = useTemplateRef<HTMLDivElement>('stage')
const canvas = useTemplateRef<HTMLCanvasElement>('canvas')
const labelLayer = useTemplateRef<HTMLDivElement>('labelLayer')
const foot = useTemplateRef<HTMLDivElement>('foot')
const status = ref<'loading' | 'ready' | 'lost' | 'none'>('loading')
const level = ref<number | null>(null)
const room = ref<string | null>(null)
const side = ref<'back' | 'front'>('back')
const notes = ref(false)
const scene = shallowRef<HouseScene | null>(null)
let observer: ResizeObserver | null = null
let gone = false

const open = computed(() => (level.value === null ? null : (props.model.levels[level.value] ?? null)))
const chosen = computed(() => open.value?.rooms.find((r) => r.id === room.value) ?? null)
/** Largest first: when labels touch, the smaller room gives way. */
const rooms = computed(() => (open.value === null ? [] : [...open.value.rooms].sort((a, b) => roomSize(b).area - roomSize(a).area)))
const title = computed(() => open.value?.name ?? props.model.name)

const metres = new Intl.NumberFormat('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
function measure(r: Room): string {
  const { width, depth, area } = roomSize(r)
  return `${metres.format(width)} × ${metres.format(depth)} m, ${metres.format(area)} m²`
}

function goTo(next: number | null): void {
  level.value = next
  room.value = null
}
function pick(id: string | null): void {
  room.value = room.value === id ? null : id
}
function back(): void {
  if (notes.value) notes.value = false
  else if (room.value !== null) room.value = null
  else level.value = null
}

watch([level, room, side], ([l, r, s], [, , before]) => {
  scene.value?.show({ level: l, room: r }, s === before ? undefined : s)
})

function place(labels: Label[]): void {
  const layer = labelLayer.value
  if (layer === null) return
  // The panels at the bottom come first: no label half behind them.
  const taken = [...(foot.value?.children ?? [])].map((el) => {
    const q = el.getBoundingClientRect()
    return { l: q.left, r: q.right, t: q.top, b: q.bottom }
  })
  for (const el of layer.children) {
    if (!(el instanceof HTMLElement)) continue
    const label = labels.find((q) => q.id === el.dataset.room)
    const w = el.offsetWidth / 2 + 4
    const h = el.offsetHeight / 2
    const box = label === undefined ? null : { l: label.x - w, r: label.x + w, t: label.y - h, b: label.y + h }
    const free = box !== null && label?.visible === true && !taken.some((q) => box.l < q.r && box.r > q.l && box.t < q.b && box.b > q.t)
    if (free) taken.push(box)
    if (label !== undefined) el.style.transform = `translate(${label.x.toFixed(1)}px, ${label.y.toFixed(1)}px) translate(-50%, -50%)`
    el.classList.toggle('shown', free)
  }
}

function fit(): void {
  const el = stage.value
  if (el === null) return
  const wide = el.clientWidth >= 700 && el.clientWidth > el.clientHeight * 0.9
  scene.value?.resize(el.clientWidth, el.clientHeight, wide ? { top: 56, right: 24, bottom: 88, left: 24 } : { top: 96, right: 8, bottom: 190, left: 8 })
}

function onKey(e: KeyboardEvent): void {
  const steps: Record<string, [number, number, number]> = {
    ArrowLeft: [-0.12, 0, 1], ArrowRight: [0.12, 0, 1], ArrowUp: [0, -0.08, 1], ArrowDown: [0, 0.08, 1], '+': [0, 0, 0.9], '=': [0, 0, 0.9], '-': [0, 0, 1.1],
  }
  const step = steps[e.key]
  if (step === undefined) return
  e.preventDefault()
  scene.value?.nudge(...step)
}

onMounted(async () => {
  if (canvas.value === null || stage.value === null) return
  try {
    const { HouseScene } = await import('./scene/HouseScene')
    // The page can be left while the 3D code is still loading.
    if (gone) return
    scene.value = new HouseScene(
      canvas.value,
      props.model,
      {
        ready: () => (status.value = 'ready'),
        labels: place,
        room: pick,
        lost: (lost) => (status.value = lost ? 'lost' : 'loading'),
      },
      window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    )
    fit()
    observer = new ResizeObserver(fit)
    observer.observe(stage.value)
  } catch {
    // No WebGL, or not enough memory: the same rooms as a list.
    status.value = 'none'
  }
})
onBeforeUnmount(() => {
  gone = true
  observer?.disconnect()
  scene.value?.dispose()
  scene.value = null
})
</script>

<template>
  <RoomList
    v-if="status === 'none'"
    :model="model"
  >
    <slot />
  </RoomList>
  <div
    v-else
    ref="stage"
    class="stage"
    @keydown.esc="back"
  >
    <canvas
      ref="canvas"
      class="canvas"
      :class="{ shown: status === 'ready' }"
      tabindex="0"
      role="application"
      :aria-label="`${title} in 3D. Draai met de pijltjestoetsen, zoom met plus en min.`"
      @keydown="onKey"
    />
    <div
      ref="labelLayer"
      class="labels"
    >
      <button
        v-for="r in rooms"
        :key="r.id"
        type="button"
        class="label"
        :class="{ chosen: r.id === room }"
        :data-room="r.id"
        :aria-pressed="r.id === room"
        @click="pick(r.id)"
      >
        <span>{{ r.name }}</span>
      </button>
    </div>

    <header class="head">
      <div>
        <h1>{{ title }}</h1>
        <p v-if="example">
          Verzonnen voorbeeldhuis
        </p>
      </div>
      <slot />
    </header>

    <p
      v-if="status !== 'ready'"
      class="busy"
      role="status"
    >
      {{ status === 'lost' ? 'Het 3D-beeld is even weg en komt vanzelf terug…' : 'Huis wordt opgebouwd…' }}
    </p>

    <div
      ref="foot"
      class="foot"
    >
      <section
        v-if="chosen !== null"
        class="glass info"
        aria-live="polite"
      >
        <div>
          <h2>{{ chosen.name }}</h2>
          <p>{{ measure(chosen) }}</p>
          <p class="muted">
            {{ chosen.estimated ? 'Maten geschat' : 'Maten van de plattegrond' }}
          </p>
        </div>
        <button
          type="button"
          class="icon"
          aria-label="Terug naar de verdieping"
          @click="room = null"
        >
          <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            width="20"
            height="20"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
          ><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
      </section>
      <section
        v-else-if="notes"
        id="huis-schattingen"
        class="glass info"
      >
        <div>
          <h2>Geschat, nog niet gemeten</h2>
          <ul>
            <li
              v-for="line in model.estimates"
              :key="line"
            >
              {{ line }}
            </li>
          </ul>
        </div>
        <button
          type="button"
          class="icon"
          aria-label="Sluiten"
          @click="notes = false"
        >
          <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            width="20"
            height="20"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
          ><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
      </section>
      <div
        v-else
        class="extra"
      >
        <button
          v-if="level === null"
          type="button"
          class="glass chip"
          @click="side = side === 'back' ? 'front' : 'back'"
        >
          {{ side === 'back' ? 'Voorkant bekijken' : 'Achterkant bekijken' }}
        </button>
        <button
          v-if="model.estimates.length > 0"
          type="button"
          class="glass chip"
          aria-controls="huis-schattingen"
          :aria-expanded="notes"
          @click="notes = true"
        >
          Wat is geschat?
        </button>
      </div>

      <nav
        class="glass levels"
        aria-label="Verdieping"
      >
        <button
          type="button"
          :aria-current="level === null ? 'true' : undefined"
          @click="goTo(null)"
        >
          Buiten
        </button>
        <button
          v-for="(l, i) in model.levels"
          :key="l.id"
          type="button"
          :aria-label="l.name"
          :aria-current="level === i ? 'true' : undefined"
          @click="goTo(i)"
        >
          <span class="long">{{ l.name }}</span>
          <span class="short">{{ l.short ?? l.name }}</span>
        </button>
      </nav>
    </div>
  </div>
</template>

<style scoped>
.stage {
  position: fixed;
  inset: 0;
  overflow: hidden;
  background: radial-gradient(circle at 50% 38%, #f1ece3, #d9cfc0);
  overscroll-behavior: none;
  user-select: none;
  -webkit-user-select: none;
}

.canvas {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
  touch-action: none;
  transition: opacity 500ms ease;
}

.canvas.shown {
  opacity: 1;
}

.canvas:focus-visible {
  outline: 3px solid var(--color-accent);
  outline-offset: -3px;
}

.labels {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.label {
  position: absolute;
  top: 0;
  left: 0;
  display: grid;
  place-items: center;
  width: max-content;
  min-height: var(--target-min);
  padding: 0;
  border: 0;
  background: none;
  color: #fff;
  font: inherit;
  font-size: 0.8125rem;
  font-weight: 600;
  line-height: 1.2;
  opacity: 0;
  visibility: hidden;
  cursor: pointer;
  transition: opacity 180ms ease;
}

.label.shown {
  opacity: 1;
  visibility: visible;
  pointer-events: auto;
}

.label span {
  max-width: 124px;
  padding: 5px 11px;
  border-radius: 15px;
  background: rgb(38 34 30 / 82%);
}

.label.chosen span {
  background: var(--color-accent);
}

.head {
  position: absolute;
  inset: 0 0 auto;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  padding: max(20px, env(safe-area-inset-top)) max(24px, env(safe-area-inset-right)) 0 max(24px, env(safe-area-inset-left));
  pointer-events: none;
}

h1,
h2,
p,
ul {
  margin: 0;
}

h1 {
  font-size: 1.5rem;
  line-height: 1.25;
}

h2 {
  font-size: 1.0625rem;
}

ul {
  padding-left: 18px;
}

.busy {
  position: absolute;
  inset: 50% 0 auto;
  color: var(--color-text-muted);
  text-align: center;
}

.foot {
  position: absolute;
  inset: auto 0 0;
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px;
  padding: 0 max(24px, env(safe-area-inset-right)) max(20px, env(safe-area-inset-bottom)) max(24px, env(safe-area-inset-left));
  pointer-events: none;
}

.foot > * {
  pointer-events: auto;
}

.glass {
  border: 1px solid rgb(255 255 255 / 70%);
  background: rgb(255 253 250 / 93%);
  box-shadow: 0 6px 24px rgb(60 45 30 / 14%);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
}

.levels {
  display: flex;
  order: 2;
  gap: 2px;
  padding: 4px;
  border-radius: 28px;
}

.levels button,
.chip {
  min-height: var(--target-min);
  padding: 0 16px;
  border-radius: var(--radius-pill);
  color: var(--color-text);
  font: inherit;
  font-size: 0.9375rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.levels button {
  border: 0;
  background: none;
}

.levels button[aria-current] {
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

.short {
  display: none;
}

.extra {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.info {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  max-width: 380px;
  padding: 14px 8px 14px 18px;
  border-radius: 18px;
  line-height: 1.45;
}

.info > div {
  flex: 1;
}

.icon {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--target-min);
  height: var(--target-min);
  margin-top: -8px;
  border: 0;
  background: none;
  color: var(--color-text-muted);
  cursor: pointer;
}

.muted {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

@media (width < 700px), (orientation: portrait) {
  .foot {
    flex-direction: column;
    align-items: stretch;
    padding-inline: max(12px, env(safe-area-inset-left));
  }

  .head {
    padding-inline: 16px;
  }

  .extra {
    justify-content: center;
  }

  .info {
    width: 100%;
    max-width: 520px;
    margin-inline: auto;
  }

  .levels {
    width: 100%;
    max-width: 520px;
    margin-inline: auto;
  }

  .levels button {
    flex: 1;
    padding: 0 6px;
  }
}

@media (width < 560px) {
  .levels button {
    font-size: 0.8125rem;
  }

  .long {
    display: none;
  }

  .short {
    display: inline;
  }
}

@media (prefers-reduced-motion: reduce) {
  .canvas,
  .label {
    transition: none;
  }
}
</style>
