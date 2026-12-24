<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, useTemplateRef, watch } from 'vue'

import type { HouseContext } from './context'
import HouseFoot from './HouseFoot.vue'
import HouseHead from './HouseHead.vue'
import { placeLabels } from './labels'
import { marks } from './marks'
import { flows, type FlowView } from './model/flow'
import { lineOf, overviewOf } from './model/overview'
import type { Box, Free } from './model/placing'
import type { HouseModel } from './model/schema'
import PanelBody from './panels/PanelBody.vue'
import PanelLayer from './panels/PanelLayer.vue'
import PlacePanel from './panels/PlacePanel.vue'
import { keepPicture, lastPicture } from './picture'
import RoomList from './RoomList.vue'
import type { HouseScene } from './scene/HouseScene'
import type { HouseNow, Label, Move } from './scene/view'
import { useEditing } from './useEditing'
import { useFurniture } from './useFurniture'
import { hasSheet, usePanels, type Screen } from './usePanels'
import { newPlace, useVisit } from './useVisit'
import { useWords } from './useWords'

/**
 * The 3D house with its controls. Vue owns the buttons, texts and panels; the scene is plain Three.js and stays outside
 * Vue's reactivity. Labels and panels are moved directly in the DOM, once per drawn frame.
 */
const props = defineProps<{ model: HouseModel; context?: HouseContext | null; example?: boolean }>()

const stage = useTemplateRef<HTMLDivElement>('stage')
const canvas = useTemplateRef<HTMLCanvasElement>('canvas')
const labelLayer = useTemplateRef<HTMLDivElement>('labelLayer')
const head = useTemplateRef<{ root: HTMLElement | null; covers: () => Element[] }>('head')
const foot = useTemplateRef<{ root: HTMLElement | null }>('foot')
const layer = useTemplateRef('layer')
const status = ref<'loading' | 'ready' | 'lost' | 'none'>('loading')
/** A floor was asked for that is not ready yet; said only when it takes a while. */
const waiting = ref(false)
const place = newPlace()
const { level, room, cut, side, energy, filter } = place
const streams = ref(true)
const tint = ref(false)
/** The device shown in the list for a screen without 3D. */
const listed = ref<string | null>(null)
const screen = ref<Screen>(screenKind())
const sheet = computed(() => hasSheet(screen.value))
const scene = shallowRef<HouseScene | null>(null)
let docked = { left: 0, right: 0, top: 0, bottom: 0, object: 0 }
let observer: ResizeObserver | null = null
let gone = false

function screenKind(): Screen {
  if (Math.min(window.innerWidth, window.innerHeight) < 600) return 'phone'
  if (window.innerHeight >= window.innerWidth) return 'tall'
  return window.matchMedia('(pointer: coarse)').matches ? 'tablet' : 'laptop'
}

const context = computed(() => props.context ?? null)
const data = computed(() => context.value?.data ?? null)
const panels = usePanels(screen, (id) => {
  const [kind, object] = id.split(':')
  if (kind === 'device') return props.context?.file.devices.some((d) => d.id === object) ?? false
  return kind === 'room' ? props.model.levels.some((l) => l.rooms.some((r) => r.id === object)) : kind === 'stream'
})
const edit = useEditing(() => context.value, () => ({ level: level.value, room: room.value }))
const furniture = useFurniture(() => context.value, () => level.value, edit)
const arranging = computed(() => edit.on.value && furniture.on.value)
const visit = useVisit(place, () => props.model, () => context.value, panels, edit, {
  stay: (id) => {
    scene.value?.stay(id)
  },
  makeRoom,
})
const { connection, note } = useWords(() => context.value)
const open = computed(() => (level.value === null ? null : (props.model.levels[level.value] ?? null)))
const title = computed(() => open.value?.name ?? props.model.name)
const shown = computed<FlowView>(() => ({ level: level.value, room: room.value, energy: energy.value, shown: streams.value }))
const flowing = computed(() => (data.value === null || context.value === null ? new Map() : flows(props.model, context.value.file, shown.value, data.value.energy.value, data.value.devices.value)))
// The corners of a chosen stream must not lie behind the names of devices.
const labels = computed(() => (edit.route.value !== null || arranging.value ? [] : marks(props.model, context.value, shown.value, filter.value, [...flowing.value.keys()], edit.on.value, cut.value !== null)))

/** After sunset the whole page turns dark, like the sky behind it. */
const dark = computed(() => (now.value?.sky.sun.elevation ?? 20) < -2)

/** The whole house from outside, with nothing being arranged. */
const outside = computed(() => level.value === null && cut.value === null && !edit.on.value)

/** From outside: how much asks for attention and how much is on. The panel behind it names them. */
const line = computed(() => {
  if (!outside.value || data.value === null || context.value === null) return null
  const { devices, energy: power, live, moment } = data.value
  return lineOf(overviewOf(context.value.file.devices, devices.value, power.value.use, live.value && moment.live.value), devices.value)
})

/** The panel of a room or device stands at the edge. When the house then keeps too little room, weather and energy go back to their buttons. */
const ROOMY = 316 + 700
function makeRoom(): void {
  if (sheet.value) return
  let free = (stage.value?.clientWidth ?? Infinity) - docked.left - docked.right
  for (const [id, width] of [['weather', 288], ['energy', 336]] as const) {
    if (free >= ROOMY || !visit.isOpen(id) || panels.pinned(id)) continue
    panels.hide(id)
    free += width
  }
}

watch([level, room, side, cut, () => visit.view.value.device], ([, , s], [, , before]) => {
  scene.value?.show(visit.view.value, s === before ? undefined : s)
})
watch(() => context.value?.file, (file) => {
  if (file !== undefined) scene.value?.furnish(file)
})
watch([edit.scene, arranging, furniture.together], ([next]) => {
  scene.value?.edit({ ...next, furniture: arranging.value, together: furniture.together.value })
})
watch(furniture.layout, (next) => {
  scene.value?.arrange(next)
})
// Whoever opens a floor with furniture to arrange it most likely comes for that.
watch(edit.on, (on) => {
  furniture.arrange(on && furniture.room.value !== null)
})
function onMoved(move: Move): void {
  if (move.kind === 'piece') furniture.put(move.id, move.pose)
  else edit.moved(move)
}
const toward = (x: number, y: number): [number, number] => scene.value?.toward(x, y) ?? [x, y]
const now = computed<HouseNow | null>(() => {
  if (data.value === null) return null
  return { devices: data.value.devices.value, rooms: data.value.rooms.value, streams: flowing.value, home: data.value.home.value, tint: tint.value, ghost: energy.value, sky: data.value.sky.value, open: data.value.open.value }
})
watch(now, (next) => {
  if (next !== null) scene.value?.update(next)
})
// New texts have another size, so the labels are laid out again.
watch(labels, async () => {
  await nextTick()
  if (last.length > 0) onLabels(last)
})

let last: Label[] = []
function onLabels(next: Label[]): void {
  last = next
  if (labelLayer.value === null) return
  // The panels and bars come first: no label half behind them.
  const taken: Box[] = [...(layer.value?.place(next) ?? []), ...[...(foot.value?.root?.children ?? []), ...(head.value?.covers() ?? [])].map((el) => {
    const q = el.getBoundingClientRect()
    return { l: q.left, t: q.top, w: q.width, h: q.height }
  })]
  placeLabels(labelLayer.value, next, taken)
}

/** Where panels may stand: under the title, above the buttons. */
function area(): Free {
  const el = stage.value
  const box = foot.value?.root?.getBoundingClientRect()
  return { width: el?.clientWidth ?? 0, height: el?.clientHeight ?? 0, top: (head.value?.root?.offsetHeight ?? 60) + 12, bottom: el === null || box === undefined ? 80 : el.clientHeight - box.top + 12 }
}
function fit(): void {
  const el = stage.value
  if (el === null) return
  screen.value = screenKind()
  const { clientWidth: w, clientHeight: h } = el
  const { top, bottom } = area()
  const wide = w > h
  // On a wide screen the house stands between the panels, on a tall one below them.
  // A long panel on the right keeps its side; the house takes the rest.
  const long = sheet.value ? 0 : docked.top - top > h * 0.36 ? docked.right : 0
  const tall = sheet.value ? 0 : Math.min(h * 0.36, Math.max(0, docked.top - top))
  scene.value?.resize(w, h, wide ? { top: top - 12, bottom: bottom - 4, left: 16 + docked.left, right: 16 + docked.right + docked.object } : { top: top + tall, bottom: bottom + docked.bottom, left: 8, right: 8 + long })
}
function onDocked(sides: typeof docked): void {
  if (Object.entries(sides).every(([k, v]) => Math.abs(docked[k as keyof typeof docked] - v) < 2)) return
  docked = sides
  fit()
}

/** In the edit mode the keys move what is chosen. */
function onEditKey(e: KeyboardEvent): boolean {
  const piece = arranging.value && furniture.chosen.value !== null
  if (edit.device.value === null && !piece) return false
  const moves: Record<string, [number, number]> = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] }
  const move = moves[e.key]
  if (move !== undefined) {
    const [dx, dy] = toward(...move)
    if (piece) furniture.slide(dx * 0.05, dy * 0.05)
    else edit.slide(dx * 0.05, dy * 0.05, 0)
  } else if (piece && (e.key === '[' || e.key === ']')) furniture.turn(e.key === '[' ? 15 : -15)
  else if (e.key === 'PageUp') edit.slide(0, 0, 0.05)
  else if (e.key === 'PageDown') edit.slide(0, 0, -0.05)
  else if (e.key === '[') edit.turn(15)
  else if (e.key === ']') edit.turn(-15)
  else return false
  e.preventDefault()
  return true
}
function onKey(e: KeyboardEvent): void {
  if (onEditKey(e)) return
  const steps: Record<string, [number, number, number]> = {
    ArrowLeft: [-0.12, 0, 1], ArrowRight: [0.12, 0, 1], ArrowUp: [0, -0.08, 1], ArrowDown: [0, 0.08, 1], '+': [0, 0, 0.9], '=': [0, 0, 0.9], '-': [0, 0, 1.1],
  }
  const step = steps[e.key]
  if (step === undefined) return
  e.preventDefault()
  scene.value?.nudge(...step)
}

/** Keeps what is in view now for the next time, only the plain house from outside and in the present. */
let later: ReturnType<typeof setTimeout> | null = null
const PICTURE_MS = 300_000
async function takePicture(): Promise<void> {
  const plain = level.value === null && cut.value === null && side.value === 'back' && !energy.value && !edit.on.value && data.value?.moment.live.value !== false
  if (!props.example && plain && status.value === 'ready' && document.visibilityState === 'visible') await keepPicture((await scene.value?.picture()) ?? null)
  if (!gone) later = setTimeout(() => void takePicture(), PICTURE_MS)
}
onMounted(async () => {
  if (canvas.value === null || stage.value === null || labelLayer.value === null) return
  try {
    const { HouseScene } = await import('./scene/HouseScene')
    // The page can be left while the 3D code is still loading.
    if (gone) return
    scene.value = new HouseScene(
      canvas.value,
      labelLayer.value,
      props.model,
      {
        haze: (colour) => stage.value?.style.setProperty('--haze', colour),
        ready: () => {
          status.value = 'ready'
          later = setTimeout(() => void takePicture(), 600)
        },
        labels: onLabels,
        tap: visit.tap,
        moved: onMoved,
        furnished: (rooms) => (furniture.rooms.value = rooms),
        lost: (lost) => (status.value = lost ? 'lost' : 'loading'),
        waiting: (on) => (waiting.value = on),
      },
      window.matchMedia('(prefers-reduced-motion: reduce)').matches,
      context.value?.file ?? null,
      context.value?.source.rooms ?? null,
    )
    scene.value.arrange(furniture.layout.value)
    if (now.value !== null) scene.value.update(now.value)
    fit()
    observer = new ResizeObserver(fit)
    observer.observe(stage.value)
    if (head.value?.root != null) observer.observe(head.value.root)
  } catch {
    // No WebGL, or not enough memory: the same house as a list.
    status.value = 'none'
  }
})
onBeforeUnmount(() => {
  gone = true
  if (later !== null) clearTimeout(later)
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
    <template v-if="context !== null">
      <p>{{ connection?.text }}</p>
      <template v-if="listed !== null">
        <h2>{{ context.file.devices.find((d) => d.id === listed)?.name }}</h2>
        <PanelBody
          :id="`device:${listed}`"
          :context="context"
        />
      </template>
      <h2>Weer</h2>
      <PanelBody
        id="weather"
        :context="context"
      />
      <h2>Huis en energie</h2>
      <PanelBody
        id="energy"
        :context="context"
      />
      <h2>Apparaten</h2>
      <PanelBody
        id="list"
        v-model:filter="filter"
        :context="context"
        @device="(id) => (listed = id)"
      />
    </template>
  </RoomList>
  <div
    v-else
    ref="stage"
    class="stage"
    :class="[screen, { night: dark }]"
    @keydown.esc="visit.back"
  >
    <img
      v-if="lastPicture !== null && example !== true"
      class="last"
      :src="lastPicture"
      alt=""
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
      data-layout-ignore
    >
      <button
        v-for="m in labels"
        :key="m.id"
        type="button"
        class="label"
        :class="[m.tone, { chosen: visit.isOpen(m.id), off: m.off }]"
        :data-mark="m.id"
        :aria-pressed="visit.isOpen(m.id)"
        @click="visit.pick(m.id)"
      >
        <span>{{ m.name }}<small v-if="m.detail !== null">{{ m.detail }}</small></span>
      </button>
    </div>

    <HouseHead
      ref="head"
      :title="title"
      :example="example"
      :context="context"
      :connection="connection"
      :line="line"
      :light="outside ? (context?.light.note.value ?? null) : null"
      :panels="panels"
      :is-open="visit.isOpen"
    >
      <slot />
    </HouseHead>

    <p
      v-if="status !== 'ready' && (status === 'lost' || lastPicture === null || example === true)"
      class="busy"
      role="status"
    >
      {{ status === 'lost' ? 'Het 3D-beeld is even weg en komt vanzelf terug…' : 'Huis wordt opgebouwd…' }}
    </p>

    <p
      v-if="waiting"
      class="waiting"
      role="status"
    >
      Kamers laden…
    </p>

    <PanelLayer
      ref="layer"
      v-model:filter="filter"
      v-model:streams="streams"
      v-model:tint="tint"
      :panels="panels"
      :context="context"
      :model="model"
      :screen="screen"
      :area="area"
      @arrange="visit.startEditing"
      @device="visit.openDevice"
      @room="visit.openRoom"
      @close="visit.close"
      @docked="onDocked"
    >
      <template #place>
        <PlacePanel
          v-if="context !== null"
          :context="context"
          :edit="edit"
          :furniture="furniture"
          :level="level"
          :toward="toward"
          @look="visit.look"
          @level="visit.goTo"
          @put="(id) => { edit.putHere(id); visit.look(id) }"
          @done="panels.hide('place')"
        />
      </template>
    </PanelLayer>

    <HouseFoot
      ref="foot"
      v-model:energy="energy"
      v-model:filter="filter"
      :model="model"
      :context="context"
      :screen="screen"
      :panels="panels"
      :visit="visit"
      :editing="edit.on.value"
      :side="side"
      :note="note"
    />
  </div>
</template>

<style scoped>
.stage {
  position: fixed;
  inset: 0;
  overflow: hidden;
  background: var(--haze);
  color: var(--color-text);
  overscroll-behavior: none;
  user-select: none;
  -webkit-user-select: none;
}

.last {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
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
  /* Above the lines to the panels, below the panels themselves. */
  position: absolute;
  z-index: 1;
  inset: 0;
  overflow: hidden;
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
  touch-action: none;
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
  max-width: 190px;
  padding: 5px 11px;
  border-radius: 15px;
  background: rgb(38 34 30 / 82%);
}

.label small {
  display: block;
  font-size: 0.75rem;
  font-variant-numeric: tabular-nums;
  font-weight: 500;
}

.label:not(.room) span {
  border: 1px solid var(--edge);
  background: var(--glass);
  box-shadow: 0 3px 12px rgb(60 45 30 / 18%);
  color: var(--color-text);
}

.label.solar span {
  border-color: #c98500;
}

.label.grid span {
  border-color: #2a78d6;
}

.label.warning span {
  border-color: #d58a1e;
  background: var(--warm);
}

.label.off span {
  color: var(--color-text-muted);
}

.label.chosen span {
  outline: 2px solid var(--color-accent);
  outline-offset: 1px;
}

h2,
p {
  margin: 0;
}

.busy {
  position: absolute;
  inset: 50% 0 auto;
  color: var(--color-text-muted);
  text-align: center;
}

/* Only seen when it takes longer than the flight of the camera. */
.waiting {
  position: absolute;
  z-index: 1;
  inset: 46% auto auto 50%;
  padding: 8px 16px;
  border: 1px solid var(--edge);
  border-radius: 20px;
  background: var(--glass);
  font-size: 0.875rem;
  font-weight: 600;
  opacity: 0;
  pointer-events: none;
  transform: translateX(-50%);
  animation: appear 200ms ease 700ms forwards;
}

@keyframes appear {
  to {
    opacity: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .canvas,
  .label {
    transition: none;
  }
}
</style>
