<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, useTemplateRef, watch } from 'vue'

import type { HouseContext } from '../context'
import type { Filter } from '../model/devices'
import { streamFacts } from '../model/flow'
import { labelNames } from '../model/moment'
import { beside, edgePoint, inside, settle, type Box, type Free } from '../model/placing'
import type { Label } from '../scene/view'
import { hasSheet, type PanelId, type Panels, type Screen } from '../usePanels'
import HousePanel from './HousePanel.vue'
import InfoPanel from './InfoPanel.vue'
import PanelBody from './PanelBody.vue'

/**
 * The floating panels. On a laptop or tablet each stands on a free spot, with a thin line to its object; on a phone
 * and an upright tablet one panel is a sheet at the bottom. Positions go straight to the DOM, because they follow the camera.
 */
const props = defineProps<{ panels: Panels; context: HouseContext | null; model: HouseContext['model']; screen: Screen; area: () => Free }>()
const emit = defineEmits<{ arrange: []; device: [id: string]; room: [level: number, id: string]; close: [id: PanelId]; docked: [sides: { left: number; right: number; bottom: number; top: number; object: number }] }>()
const filter = defineModel<Filter | null>('filter', { required: true })
const streams = defineModel<boolean>('streams', { required: true })
const tint = defineModel<boolean>('tint', { required: true })

const layer = useTemplateRef<HTMLDivElement>('layer')
const lines = useTemplateRef<SVGSVGElement>('lines')
const widths: Record<string, number> = { overview: 320, weather: 272, energy: 320, list: 320, info: 330, place: 310, device: 296, room: 296, stream: 280 }
const kindOf = (id: PanelId): string => id.split(':')[0] ?? ''
const sheet = computed(() => hasSheet(props.screen))
/** While dragging, before the place is saved. */
const dragged = reactive(new Map<PanelId, { l: number; t: number }>())
const boxes = new Map<PanelId, Box>()
const sides = new Map<PanelId, number>()
let labels: Label[] = []
const STRIP = 316
/** Left side of the strip for the panel of an object, when there is one. */
let strip: number | null = null

/** Docked panels first, so the panel of an object goes around them. */
const order = computed(() => {
  const rank = (id: PanelId): number => (props.panels.spot(id) !== null ? 0 : ['weather', 'energy'].includes(id) ? 1 : id.includes(':') ? 3 : 2)
  return [...props.panels.open.value].sort((a, b) => rank(a) - rank(b))
})

function title(id: PanelId): string {
  const [kind, object = ''] = id.split(':')
  if (kind === 'overview') return props.context?.data.moment.live.value === false ? 'Toen in huis' : 'Nu in huis'
  if (kind === 'weather') return 'Weer'
  if (kind === 'energy') return 'Huis en energie'
  if (kind === 'list') return 'Apparaten'
  if (kind === 'info') return 'Weergave en uitleg'
  if (kind === 'place') return 'Indelen'
  const { context } = props
  if (kind === 'stream' && context !== null) return streamFacts(object, context.file, context.data.energy.value, context.data.devices.value, context.data.value).title
  if (kind === 'device') return context?.file.devices.find((d) => d.id === object)?.name ?? object
  return props.model.levels.flatMap((l) => l.rooms).find((r) => r.id === object)?.name ?? object
}
function badge(id: PanelId): string | null {
  if (id === 'list' || id === 'info' || id === 'place' || props.context === null) return null
  if (props.context.data.moment.live.value && !props.context.data.live.value) return 'Niet live'
  return labelNames[props.context.data.moment.label.value]
}

function place(next: Label[] = labels): Box[] {
  labels = next
  const root = layer.value
  if (root === null) return []
  const elements = new Map([...root.children].flatMap((el) => (el instanceof HTMLElement && el.dataset.panel !== undefined ? [[el.dataset.panel, el] as const] : [])))
  if (sheet.value) {
    return [...elements.values()].map((el) => {
      // Left behind when a tablet is turned upright.
      el.style.transform = ''
      el.style.visibility = ''
      const q = el.getBoundingClientRect()
      return { l: q.left, t: q.top, w: q.width, h: q.height }
    })
  }
  const free = props.area()
  root.style.setProperty('--free', `${String(Math.round(free.height - free.top - free.bottom))}px`)
  const taken: Box[] = []
  const paths = new Map<PanelId, { from: { x: number; y: number }; to: { x: number; y: number } }>()
  for (const id of order.value) {
    const el = elements.get(id)
    if (el === undefined) continue
    const size = { w: el.offsetWidth, h: el.offsetHeight }
    const at = id.includes(':') ? labels.find((q) => q.id === id && q.visible) : undefined
    const hand = dragged.get(id)
    const saved = props.panels.spot(id)
    let box: Box
    if (hand !== undefined) box = inside({ ...hand, ...size }, free)
    else if (saved !== null) box = settle({ l: saved.x * (free.width - size.w), t: free.top + saved.y * Math.max(0, free.height - free.top - free.bottom - size.h), ...size }, taken, free)
    else if (strip !== null && id.includes(':')) box = settle({ l: strip, t: (at?.y ?? free.height / 2) - size.h * 0.4, ...size }, taken, free)
    else if (at !== undefined) {
      const chosen = beside(at, size, taken, free, sides.get(id) ?? -1, id.startsWith('room:') ? 120 : undefined)
      sides.set(id, chosen.side)
      box = chosen.box
    } else {
      const before = id.includes(':') ? boxes.get(id) : undefined
      box = settle(before ?? { l: id === 'energy' ? free.width : 0, t: 0, ...size }, taken, free)
    }
    boxes.set(id, box)
    taken.push(box)
    el.style.transform = `translate(${box.l.toFixed(1)}px, ${box.t.toFixed(1)}px)`
    el.style.visibility = 'visible'
    if (at !== undefined) paths.set(id, { from: at, to: edgePoint(at, box) })
  }
  for (const line of lines.value?.children ?? []) {
    const path = paths.get(line.getAttribute('data-line') ?? '')
    line.setAttribute('d', path === undefined ? '' : `M${path.from.x.toFixed(1)} ${path.from.y.toFixed(1)}L${path.to.x.toFixed(1)} ${path.to.y.toFixed(1)}`)
  }
  return taken
}

/** Tells the page how much room the standing panels take, so the house is drawn in what is left. */
function report(): void {
  const root = layer.value
  if (root === null) return
  strip = null
  place()
  if (sheet.value) {
    const box = root.querySelector('[data-panel]')?.getBoundingClientRect()
    const landscape = window.innerWidth > window.innerHeight
    emit('docked', { left: 0, top: 0, right: box !== undefined && landscape ? box.width : 0, bottom: box !== undefined && !landscape ? box.height : 0, object: 0 })
    return
  }
  const standing = order.value.filter((id) => !id.includes(':')).flatMap((id) => boxes.get(id) ?? [])
  const { width, height } = props.area()
  const left = Math.max(0, ...standing.filter((b) => b.l + b.w / 2 < width / 2).map((b) => b.l + b.w))
  const right = Math.max(0, ...standing.filter((b) => b.l + b.w / 2 >= width / 2).map((b) => width - b.l))
  // On a wide screen the panel of a room or device gets a strip of its own, so it does not cover what it is about.
  const loose = order.value.some((id) => id.includes(':') && props.panels.spot(id) === null)
  const object = loose && width > height && width - left - right > STRIP + 240 ? STRIP : 0
  if (object > 0) {
    strip = width - right - STRIP + 4
    place()
  }
  emit('docked', { left, right, object, bottom: 0, top: Math.max(0, ...standing.map((b) => b.t + b.h)) })
}

function drag(id: PanelId, dx: number, dy: number): void {
  const box = boxes.get(id)
  if (box === undefined) return
  const next = inside({ ...box, l: box.l + dx, t: box.t + dy }, props.area())
  dragged.set(id, { l: next.l, t: next.t })
  place()
}
function drop(id: PanelId): void {
  const box = boxes.get(id)
  if (!dragged.delete(id) || box === undefined) return
  const free = props.area()
  props.panels.move(id, { x: box.l / Math.max(1, free.width - box.w), y: (box.t - free.top) / Math.max(1, free.height - free.top - free.bottom - box.h) })
  void nextTick(report)
}
function reset(id: PanelId): void {
  props.panels.move(id, null)
  void nextTick(report)
}

let observer: ResizeObserver | null = null
function watchSizes(): void {
  observer?.disconnect()
  for (const el of layer.value?.children ?? []) observer?.observe(el)
}
onMounted(() => {
  observer = new ResizeObserver(report)
  watchSizes()
  report()
})
onBeforeUnmount(() => observer?.disconnect())
watch(
  () => [props.panels.open.value.join(), props.screen],
  async () => {
    await nextTick()
    watchSizes()
    report()
  },
)
defineExpose({ place, report })
</script>

<template>
  <div class="panels">
    <svg
      ref="lines"
      class="lines"
      aria-hidden="true"
    >
      <path
        v-for="id in panels.open.value.filter((q) => q.includes(':') && !sheet)"
        :key="id"
        :data-line="id"
      />
    </svg>
    <div
      ref="layer"
      :class="{ sheet }"
    >
      <div
        v-for="id in panels.open.value"
        :key="id"
        :data-panel="id"
        class="spot"
        :style="sheet ? undefined : { width: `${widths[kindOf(id)] ?? 296}px` }"
      >
        <HousePanel
          :title="title(id)"
          :badge="badge(id)"
          :live="context?.data.live.value === true && context.data.moment.live.value"
          :pinned="panels.pinned(id)"
          :pinnable="!sheet && id !== 'place'"
          :movable="!sheet"
          @close="emit('close', id)"
          @pin="panels.pin(id)"
          @drag="(dx, dy) => drag(id, dx, dy)"
          @dropped="drop(id)"
          @reset="reset(id)"
        >
          <InfoPanel
            v-if="id === 'info'"
            v-model:streams="streams"
            v-model:tint="tint"
            :model="model"
            :file="context?.file ?? null"
            :arrange="screen === 'phone'"
            @arrange="emit('arrange')"
          />
          <slot
            v-else-if="id === 'place'"
            name="place"
          />
          <PanelBody
            v-else-if="context !== null"
            :id="id"
            v-model:filter="filter"
            :context="context"
            @device="(q) => emit('device', q)"
            @room="(level, q) => emit('room', level, q)"
          />
        </HousePanel>
      </div>
    </div>
  </div>
</template>

<style scoped>
.panels {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.lines {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}

.lines path {
  fill: none;
  stroke: rgb(58 50 43 / 75%);
  stroke-width: 1.5;
}

.spot {
  position: absolute;
  z-index: 2;
  top: 0;
  left: 0;
  visibility: hidden;
  pointer-events: auto;
}

.spot > * {
  max-height: var(--free, 70dvh);
}

.sheet .spot {
  inset: auto 12px calc(max(20px, env(safe-area-inset-bottom)) + 62px);
  max-width: 520px;
  margin-inline: auto;
  visibility: visible;
}

.sheet .spot > * {
  max-height: 50dvh;
}

@media (orientation: landscape) {
  .sheet .spot {
    inset: 72px max(12px, env(safe-area-inset-right)) auto auto;
    width: 320px;
  }

  .sheet .spot > * {
    max-height: calc(100dvh - 84px);
  }
}
</style>
