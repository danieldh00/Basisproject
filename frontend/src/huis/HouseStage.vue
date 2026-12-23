<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, useTemplateRef, watch } from 'vue'

import type { HouseContext } from './context'
import { marks, nearby } from './marks'
import { filterNames, isOutdoors, type Filter } from './model/devices'
import { flows, type FlowView } from './model/flow'
import { periodName } from './model/history'
import { degrees, time, watts } from './model/live'
import { labelNames } from './model/moment'
import type { Box, Free } from './model/placing'
import type { HouseModel } from './model/schema'
import type { Where } from './model/walk'
import DaySlider from './panels/DaySlider.vue'
import PanelBody from './panels/PanelBody.vue'
import PanelLayer from './panels/PanelLayer.vue'
import PlacePanel from './panels/PlacePanel.vue'
import WalkStick from './panels/WalkStick.vue'
import WeatherIcon from './panels/WeatherIcon.vue'
import RoomList from './RoomList.vue'
import type { HouseNow, HouseScene, Label } from './scene/HouseScene'
import { useEditing } from './useEditing'
import { keepPicture, lastPicture } from './picture'
import { summary } from './model/summary'
import { hasSheet, usePanels, type Screen } from './usePanels'

/**
 * The 3D house with its controls. Vue owns the buttons, texts and panels; the scene is plain Three.js and stays outside
 * Vue's reactivity. Labels and panels are moved directly in the DOM, once per drawn frame.
 */
const props = defineProps<{ model: HouseModel; context?: HouseContext | null; example?: boolean }>()

const stage = useTemplateRef<HTMLDivElement>('stage')
const canvas = useTemplateRef<HTMLCanvasElement>('canvas')
const labelLayer = useTemplateRef<HTMLDivElement>('labelLayer')
const head = useTemplateRef<HTMLElement>('head')
const foot = useTemplateRef<HTMLDivElement>('foot')
const layer = useTemplateRef('layer')
const status = ref<'loading' | 'ready' | 'lost' | 'none'>('loading')
const level = ref<number | null>(null)
const room = ref<string | null>(null)
/** The device the camera went to, as long as its panel is open. */
const near = ref<string | null>(null)
const side = ref<'back' | 'front'>('back')
/** The house cut through, seen from the left or the right. */
const cut = ref<-1 | 1 | null>(null)
const energyView = ref(false)
const streams = ref(true)
const tint = ref(false)
const filter = ref<Filter | null>(null)
/** Where someone walks through the house; null when looking at it from above. */
const walking = shallowRef<Where | null>(null)
/** The first seconds of a walk: how to walk. */
const hint = ref(false)
let hintTimer: ReturnType<typeof setTimeout> | null = null
const coarse = window.matchMedia('(pointer: coarse)').matches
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
const allRooms = computed(() => props.model.levels.flatMap((l, i) => l.rooms.map((r) => ({ level: i, id: r.id }))))
const panels = usePanels(screen, (id) => {
  const [kind, object] = id.split(':')
  if (kind === 'device') return props.context?.file.devices.some((d) => d.id === object) ?? false
  return kind === 'room' ? allRooms.value.some((r) => r.id === object) : kind === 'stream'
})
const edit = useEditing(() => context.value, () => ({ level: level.value, room: room.value }))
const open = computed(() => (level.value === null ? null : (props.model.levels[level.value] ?? null)))
const spot = computed(() => {
  if (walking.value === null) return null
  const { level: at, room: id, inside } = walking.value
  const here = props.model.levels[at]
  return inside ? (here?.rooms.find((r) => r.id === id)?.name ?? here?.name ?? props.model.name) : 'Buiten'
})
const title = computed(() => spot.value ?? open.value?.name ?? props.model.name)
const view = computed<FlowView>(() => ({ level: level.value, room: room.value, energy: energyView.value, shown: streams.value }))
const flowing = computed(() => (data.value === null || context.value === null ? new Map() : flows(props.model, context.value.file, view.value, data.value.energy.value, data.value.devices.value)))
// The corners of a chosen stream must not lie behind the names of devices.
const labels = computed(() => (walking.value !== null ? nearby(context.value) : edit.route.value !== null ? [] : marks(props.model, context.value, view.value, filter.value, [...flowing.value.keys()], edit.on.value, cut.value !== null)))
const isOpen = (id: string): boolean => (edit.on.value ? edit.chosen.value === id : false) || panels.open.value.includes(id)
const weather = computed(() => data.value?.weather.value ?? null)
const use = computed(() => data.value?.energy.value.use ?? null)
const persons = computed(() => (data.value?.persons.value ?? []).filter((p) => p.home !== null).map((p) => `${p.name} ${p.home === true ? 'thuis' : 'weg'}`).join(', '))
const connection = computed(() => {
  const live = data.value
  if (live === null) return null
  const { moment } = live
  if (!moment.live.value) return { live: false, text: `${labelNames[moment.label.value]} · ${periodName(moment.date.value, 'day', moment.today.value)} ${time(new Date(moment.at.value).toISOString())}` }
  if (live.live.value) return { live: true, text: 'Live' }
  if (!live.loaded.value) return { live: false, text: 'Verbinden…' }
  const last = live.seenAt.value === null ? '' : ` Laatste stand van ${time(live.seenAt.value)}.`
  return { live: false, text: `${live.problem.value ?? 'Niet live: Home Assistant geeft nu geen nieuwe waarden.'}${last}` }
})

const moment = computed(() => data.value?.moment ?? null)
/** On a phone the time slider waits behind a button. */
const timing = ref(false)
const sliding = computed(() => moment.value !== null && walking.value === null && !edit.on.value && (!sheet.value || ((screen.value === 'tall' || timing.value || !moment.value.live.value) && panels.open.value.length === 0)))
/** Closing the slider on a phone goes back to the present, so an old moment never stays unnoticed. */
function toggleTime(): void {
  timing.value = !sliding.value
  if (!timing.value) moment.value?.back()
}
const note = computed(() => {
  const live = data.value
  if (live === null || live.moment.live.value) return null
  if (live.moment.label.value === 'forecast') return live.weather.value?.known === true ? 'Verwachting. Stroom en lampen zijn nog niet bekend.' : 'Voor dit moment is er nog geen verwachting.'
  if (live.record.value !== 'ready') return live.record.value === 'loading' ? 'Gegevens ophalen…' : 'Deze dag is nu niet op te halen.'
  return live.weather.value?.known === true ? null : 'Geen weer en lampen bewaard van dit moment.'
})
/** After sunset the whole page turns dark, like the sky behind it. */
const dark = computed(() => (now.value?.sky.sun.elevation ?? 20) < -2)

/** From outside: what asks for attention, what uses the most and what is on. */
const facts = computed(() => (walking.value !== null || level.value !== null || cut.value !== null || edit.on.value || data.value === null || context.value === null ? [] : summary(context.value.file.devices, data.value.devices.value)))
function openFact(id: string): void {
  if (id !== 'lights') {
    openDevice(id)
    return
  }
  filter.value = 'light'
  panels.show('list')
}

/** The panel of a room or device stands at the edge. When the house then keeps too little room, weather and energy go back to their buttons. */
const ROOMY = 316 + 700
function makeRoom(): void {
  if (sheet.value) return
  let free = (stage.value?.clientWidth ?? Infinity) - docked.left - docked.right
  for (const [id, width] of [['weather', 288], ['energy', 336]] as const) {
    if (free >= ROOMY || !isOpen(id) || panels.pinned(id)) continue
    panels.hide(id)
    free += width
  }
}
/** Panels next to an object of another view only stay when they are pinned. */
function leave(keep: string | null = null): void {
  for (const id of panels.open.value) if (id.includes(':') && id !== keep && !panels.pinned(id)) panels.hide(id)
}
function goTo(next: number | null): void {
  leave()
  cut.value = null
  level.value = next
  room.value = null
}
function toggleCut(): void {
  leave()
  level.value = null
  room.value = null
  cut.value = cut.value === null ? -1 : null
}
/** Through the house on foot, from the chosen room or from the front door. */
function walk(): void {
  if (scene.value === null) return
  for (const id of panels.open.value) panels.hide(id)
  cut.value = null
  near.value = null
  filter.value = null
  energyView.value = false
  scene.value.walk()
  hint.value = true
  hintTimer = setTimeout(() => (hint.value = false), 9000)
  canvas.value?.focus({ preventScroll: true })
}
function stopWalking(): void {
  const where = walking.value
  if (where === null) return
  leave()
  if (hintTimer !== null) clearTimeout(hintTimer)
  walking.value = null
  level.value = where.inside ? where.level : null
  room.value = null
  scene.value?.leave({ level: level.value, room: null, cut: null, device: null })
}
function openRoom(at: number, id: string): void {
  if (walking.value !== null) return
  cut.value = null
  level.value = at
  room.value = id
  makeRoom()
  panels.show(`room:${id}`)
}
function openDevice(id: string): void {
  const device = context.value?.file.devices.find((d) => d.id === id)
  if (device === undefined) return
  // Someone who walks stays where they are.
  if (walking.value !== null) {
    panels.show(`device:${id}`)
    return
  }
  const at = props.model.levels.findIndex((l) => l.id === device.level)
  const inside = props.model.levels[at]?.rooms.some((r) => r.id === device.room) ?? false
  // In the energy view of the whole house the picture stays: the stream is what was tapped.
  if (cut.value !== null) cut.value = null
  if (device.placed && !(energyView.value && level.value === null)) {
    level.value = isOutdoors(device) || at < 0 ? null : at
    room.value = inside ? (device.room ?? null) : null
  }
  makeRoom()
  panels.show(`device:${id}`)
  near.value = device.placed && level.value !== null ? id : null
}
/** Shows where a device is, without its panel. */
function look(id: string): void {
  const device = context.value?.file.devices.find((d) => d.id === id)
  if (device === undefined) return
  edit.choose(`device:${id}`)
  const at = props.model.levels.findIndex((l) => l.id === device.level)
  const next = isOutdoors(device) || at < 0 ? null : at
  if (next !== level.value) goTo(next)
}
function startEditing(): void {
  cut.value = null
  for (const id of panels.open.value) if (id.includes(':')) panels.hide(id)
  room.value = null
  filter.value = null
  edit.start()
  panels.show('place')
}
// Closing the panel, in whatever way, ends the edit mode.
watch(() => panels.open.value.includes('place'), (there) => {
  if (!there) edit.stop()
})
/** A lamp in the picture: the first tap opens its panel, the next ones switch it. Someone who walks up to it switches it at once. */
function tap(id: string | null): void {
  const device = id?.startsWith('device:') === true ? id.slice(7) : null
  const control = data.value?.control
  if (!edit.on.value && device !== null && control !== undefined && (walking.value !== null || isOpen(id ?? '')) && control.enabled.value) {
    const ability = control.ability(device)
    if (ability !== null && ability.on !== null && !ability.confirm && ability.ready) {
      if (!control.busy(device)) void control.send({ device, action: 'power', value: !ability.on })
      return
    }
  }
  pick(id)
}
/** A name in the picture; for someone who walks it is the device itself. */
function choose(id: string): void {
  if (walking.value === null) {
    pick(id)
    return
  }
  tap(id)
  canvas.value?.focus({ preventScroll: true })
}
function pick(id: string | null): void {
  if (edit.on.value) {
    if (id === null || !id.startsWith('room:')) edit.choose(id)
    else room.value = id.slice(5)
    return
  }
  if (id === null) {
    leave()
    room.value = null
    return
  }
  const [kind, object = ''] = id.split(':')
  if (panels.open.value.includes(id) && !panels.pinned(id)) close(id)
  else if (kind === 'device') openDevice(object)
  else if (kind === 'room') openRoom(level.value ?? allRooms.value.find((r) => r.id === object)?.level ?? 0, object)
  else if (context.value?.file.devices.some((d) => d.id === object)) openDevice(object)
  else panels.show(id)
}
function close(id: string): void {
  panels.hide(id)
  if (id === `room:${room.value ?? ''}`) room.value = null
}
function back(): void {
  if (edit.chosen.value !== null) {
    edit.choose(null)
    return
  }
  if (panels.back()) return
  if (walking.value !== null) {
    stopWalking()
    return
  }
  if (room.value !== null) room.value = null
  else {
    cut.value = null
    level.value = null
  }
}

const visited = computed(() => (near.value !== null && isOpen(`device:${near.value}`) ? near.value : null))
watch([level, room, side, cut, visited], ([l, r, s, c, d], [, , before]) => {
  if (walking.value !== null) return
  scene.value?.show({ level: l, room: r, cut: c, device: d }, s === before ? undefined : s)
})
watch(() => context.value?.file, (file) => {
  if (file !== undefined) scene.value?.furnish(file)
})
watch(edit.scene, (next) => {
  scene.value?.edit(next)
})
const toward = (x: number, y: number): [number, number] => scene.value?.toward(x, y) ?? [x, y]
const now = computed<HouseNow | null>(() => {
  if (data.value === null) return null
  return { devices: data.value.devices.value, rooms: data.value.rooms.value, streams: flowing.value, home: data.value.home.value, tint: tint.value, ghost: energyView.value, sky: data.value.sky.value, open: data.value.open.value }
})
watch(now, (next) => {
  if (next !== null) scene.value?.update(next)
})
// New texts have another size, so the labels are laid out again.
watch(labels, async () => {
  await nextTick()
  if (last.length > 0) place(last)
})

let last: Label[] = []
function place(next: Label[]): void {
  last = next
  const root = labelLayer.value
  if (root === null) return
  // The panels and bars come first: no label half behind them.
  const taken: Box[] = [...(layer.value?.place(next) ?? []), ...[...(foot.value?.children ?? []), ...(head.value?.querySelectorAll('h1, p, .tools, .facts button') ?? [])].map((el) => {
    const q = el.getBoundingClientRect()
    return { l: q.left, t: q.top, w: q.width, h: q.height }
  })]
  const spots = new Map(next.map((q) => [q.id, q]))
  // All sizes are read before anything is moved, so the browser lays the page out once per frame.
  const sizes = new Map([...root.children].filter((el) => el instanceof HTMLElement).map((el) => [el, [el.offsetWidth, el.offsetHeight] as const]))
  const [across, down] = [root.clientWidth, root.clientHeight]
  for (const [el, [width, height]] of sizes) {
    const id = el.dataset.mark ?? ''
    const w = width + 8
    const h = height
    const at = spots.get(id)
    // At eye level things are often half outside the picture: then the name moves to the edge.
    const label = walking.value === null || at === undefined || at.x < 0 || at.x > across ? at : { ...at, x: Math.max(w / 2, Math.min(across - w / 2, at.x)) }
    // A device keeps its own picture free: its text hangs above it.
    const up = id.startsWith('room:') ? 0 : 26
    const box = label === undefined ? null : { l: label.x - w / 2, t: label.y - up - h / 2, w, h }
    // Half outside the picture is not readable.
    const inside = box !== null && box.l >= 0 && box.t >= 4 && box.l + w <= across && box.t + h <= down
    const free = inside && label?.visible === true && !taken.some((q) => box.l < q.l + q.w && box.l + w > q.l && box.t < q.t + q.h && box.t + h > q.t)
    if (free) taken.push(box)
    if (label !== undefined) el.style.transform = `translate(${label.x.toFixed(1)}px, ${(label.y - up).toFixed(1)}px) translate(-50%, -50%)`
    el.classList.toggle('shown', free)
  }
}

/** Where panels may stand: under the title, above the buttons. */
function area(): Free {
  const el = stage.value
  const box = foot.value?.getBoundingClientRect()
  return { width: el?.clientWidth ?? 0, height: el?.clientHeight ?? 0, top: (head.value?.offsetHeight ?? 60) + 12, bottom: el === null || box === undefined ? 80 : el.clientHeight - box.top + 12 }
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
  if (edit.device.value === null) return false
  const moves: Record<string, [number, number]> = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] }
  const move = moves[e.key]
  if (move !== undefined) {
    const [dx, dy] = toward(...move)
    edit.slide(dx * 0.05, dy * 0.05, 0)
  } else if (e.key === 'PageUp') edit.slide(0, 0, 0.05)
  else if (e.key === 'PageDown') edit.slide(0, 0, -0.05)
  else if (e.key === '[') edit.turn(15)
  else if (e.key === ']') edit.turn(-15)
  else return false
  e.preventDefault()
  return true
}
function onKey(e: KeyboardEvent): void {
  // The walk listens to the keys itself.
  if (walking.value !== null || onEditKey(e)) return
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
  const plain = walking.value === null && level.value === null && cut.value === null && side.value === 'back' && !energyView.value && !edit.on.value && moment.value?.live.value !== false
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
          later = setTimeout(() => void takePicture(), 5000)
        },
        labels: place,
        tap,
        moved: edit.moved,
        walked: (where) => (walking.value = where),
        lost: (lost) => (status.value = lost ? 'lost' : 'loading'),
      },
      window.matchMedia('(prefers-reduced-motion: reduce)').matches,
      context.value?.file ?? null,
    )
    if (now.value !== null) scene.value.update(now.value)
    fit()
    observer = new ResizeObserver(fit)
    observer.observe(stage.value)
    if (head.value !== null) observer.observe(head.value)
  } catch {
    // No WebGL, or not enough memory: the same house as a list.
    status.value = 'none'
  }
})
onBeforeUnmount(() => {
  gone = true
  if (later !== null) clearTimeout(later)
  if (hintTimer !== null) clearTimeout(hintTimer)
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
    :class="[screen, { night: dark, afoot: walking !== null }]"
    @keydown.esc="back"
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
      :aria-label="walking === null ? `${title} in 3D. Draai met de pijltjestoetsen, zoom met plus en min.` : `Rondlopen door het huis. Loop met de pijltjestoetsen of W A S D, stop met Escape.`"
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
        :class="[m.tone, { chosen: isOpen(m.id), off: m.off }]"
        :data-mark="m.id"
        :aria-pressed="isOpen(m.id)"
        @click="choose(m.id)"
      >
        <span>{{ m.name }}<small v-if="m.detail !== null">{{ m.detail }}</small></span>
      </button>
    </div>

    <header
      ref="head"
      class="head"
    >
      <div class="title">
        <h1>{{ title }}</h1>
        <p v-if="example">
          Verzonnen voorbeeldhuis
        </p>
        <p
          v-if="connection !== null"
          class="state"
          :class="{ live: connection.live }"
          role="status"
        >
          {{ connection.text }}<template v-if="connection.live && persons !== ''">
            · {{ persons }}
          </template>
        </p>
        <div
          v-if="facts.length > 0"
          class="facts"
          role="group"
          aria-label="Nu in huis"
          data-layout-scroll-x
        >
          <button
            v-for="f in facts"
            :key="f.id"
            type="button"
            :class="{ warning: f.warning }"
            @click="openFact(f.id)"
          >
            {{ f.text }}
          </button>
        </div>
      </div>
      <slot />
      <div
        v-if="context !== null && walking === null"
        class="tools"
      >
        <button
          v-if="!isOpen('weather')"
          type="button"
          class="glass chip"
          :aria-label="weather?.temperature == null ? 'Weer openen' : `Weer openen, ${degrees(weather.temperature)}`"
          @click="panels.show('weather')"
        >
          <WeatherIcon :icon="weather?.icon ?? 'unknown'" />{{ weather?.temperature == null ? '–' : degrees(weather.temperature) }}
        </button>
        <button
          v-if="!isOpen('energy')"
          type="button"
          class="glass chip"
          :aria-label="use === null ? 'Energie openen' : `Energie openen, ${watts(use)}`"
          @click="panels.show('energy')"
        >
          <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            width="18"
            height="18"
            fill="#c98500"
          ><path d="M13 2L5 14h6l-1 8 9-13h-6z" /></svg>{{ use === null ? '–' : watts(use) }}
        </button>
        <button
          type="button"
          class="glass chip"
          aria-label="Apparaten"
          :aria-pressed="isOpen('list')"
          @click="panels.toggle('list')"
        >
          <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            width="18"
            height="18"
            fill="none"
            stroke="currentColor"
            stroke-width="2.2"
            stroke-linecap="round"
          ><path d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.5 15.5L20 20" /></svg><span class="wide">Apparaten</span>
        </button>
      </div>
    </header>

    <p
      v-if="status !== 'ready' && (status === 'lost' || lastPicture === null || example === true)"
      class="busy"
      role="status"
    >
      {{ status === 'lost' ? 'Het 3D-beeld is even weg en komt vanzelf terug…' : 'Huis wordt opgebouwd…' }}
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
      @arrange="startEditing"
      @device="openDevice"
      @room="openRoom"
      @close="close"
      @docked="onDocked"
    >
      <template #place>
        <PlacePanel
          v-if="context !== null"
          :context="context"
          :edit="edit"
          :level="level"
          :toward="toward"
          @look="look"
          @put="(id) => { edit.putHere(id); look(id) }"
          @done="panels.hide('place')"
        />
      </template>
    </PanelLayer>

    <div
      ref="foot"
      class="foot"
      :class="{ walk: walking !== null }"
    >
      <WalkStick
        v-if="walking !== null && coarse && !(sheet && panels.open.value.length > 0)"
        @steer="(x, y) => scene?.steerWalk(x, y)"
      />
      <p
        v-if="walking !== null && hint"
        class="glass hint"
        role="status"
      >
        {{ coarse ? 'Loop met de joystick, kijk rond met je vinger. Tik op een lamp om hem te schakelen.' : 'Loop met W A S D of de pijltjes, kijk rond door te slepen. Klik op een lamp om hem te schakelen.' }}
      </p>
      <button
        v-if="walking !== null"
        v-show="!sheet || panels.open.value.length === 0"
        type="button"
        class="glass chip stop"
        @click="stopWalking"
      >
        Stoppen
      </button>
      <div
        v-if="walking === null"
        v-show="!sheet || panels.open.value.length === 0"
        class="extra"
        :class="{ only: sliding && screen === 'phone' }"
      >
        <button
          v-if="context?.file.energy !== undefined"
          type="button"
          class="glass chip"
          :aria-pressed="energyView"
          @click="energyView = !energyView"
        >
          <span class="long">Stroom volgen</span><span class="short">Stroom</span>
        </button>
        <button
          v-if="moment !== null && screen === 'phone'"
          type="button"
          class="glass chip clock"
          :aria-pressed="sliding"
          @click="toggleTime"
        >
          Tijd
        </button>
        <button
          v-if="filter !== null"
          type="button"
          class="glass chip"
          @click="filter = null"
        >
          Alleen {{ filterNames[filter].toLowerCase() }}<span aria-hidden="true">×</span><span class="visually-hidden">, filter weghalen</span>
        </button>
        <button
          v-if="level === null && cut === null"
          type="button"
          class="glass chip"
          @click="side = side === 'back' ? 'front' : 'back'"
        >
          {{ side === 'back' ? 'Voorkant' : 'Achterkant' }}
        </button>
        <button
          v-if="cut !== null"
          type="button"
          class="glass chip"
          @click="cut = cut === -1 ? 1 : -1"
        >
          Andere kant
        </button>
        <button
          v-if="!edit.on.value"
          type="button"
          class="glass chip"
          :aria-pressed="cut !== null"
          @click="toggleCut"
        >
          Doorsnede
        </button>
        <button
          v-if="!edit.on.value && status === 'ready'"
          type="button"
          class="glass chip"
          @click="walk"
        >
          <span class="long">Rondlopen</span><span class="short">Lopen</span>
        </button>
        <button
          v-if="context !== null || model.estimates.length > 0"
          type="button"
          class="glass chip"
          :aria-pressed="isOpen('info')"
          @click="panels.toggle('info')"
        >
          Uitleg
        </button>
        <button
          v-if="context !== null && !edit.on.value && screen !== 'phone'"
          type="button"
          class="glass chip"
          @click="startEditing"
        >
          Indelen
        </button>
      </div>

      <DaySlider
        v-if="moment !== null && sliding"
        class="glass time"
        :moment="moment"
        :place="model.outside.location"
        :note="note"
      />

      <nav
        v-if="walking === null"
        class="glass levels"
        aria-label="Verdieping"
      >
        <button
          type="button"
          :aria-current="level === null && cut === null ? 'true' : undefined"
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

.head {
  position: absolute;
  isolation: isolate;
  inset: 0 0 auto;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  padding: max(16px, env(safe-area-inset-top)) max(24px, env(safe-area-inset-right)) 0 max(24px, env(safe-area-inset-left));
  pointer-events: none;
}

h1,
h2,
p {
  margin: 0;
}

h1 {
  font-size: 1.5rem;
  line-height: 1.25;
}

.busy {
  position: absolute;
  inset: 50% 0 auto;
  color: var(--color-text-muted);
  text-align: center;
}

.foot {
  position: absolute;
  z-index: 2;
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
  border: 1px solid var(--edge);
  background: var(--glass);
  box-shadow: 0 6px 24px rgb(60 45 30 / 14%);
}

.foot.walk {
  flex-direction: row;
  align-items: flex-end;
}

.hint {
  max-width: 44ch;
  margin-inline: auto;
  padding: 10px 16px;
  border-radius: 18px;
  font-size: 0.875rem;
}

.stop {
  margin-left: auto;
}

.hint + .stop {
  margin-left: 0;
}

.time {
  flex: 0 100 430px;
  min-width: 320px;
  order: 1;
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
  flex: 1 1 auto;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.extra.only > :not(.clock) {
  display: none;
}

.head::before {
  position: absolute;
  z-index: -1;
  inset: 0 0 -40px;
  background: linear-gradient(var(--haze) 55%, transparent);
  opacity: 0.88;
  content: '';
}

/* At eye level the ceiling and the sky stay in sight: the texts have a card of their own. */
.afoot .head::before {
  content: none;
}

.afoot .title {
  display: block;
  width: fit-content;
  padding: 8px 16px;
  border: 1px solid var(--edge);
  border-radius: 18px;
  background: var(--glass);
}

.head > * {
  pointer-events: auto;
}

.title {
  min-width: 0;
}

.state {
  max-width: 46ch;
  font-size: 0.875rem;
}

.state.live::before {
  display: inline-block;
  width: 8px;
  height: 8px;
  margin-right: 7px;
  border-radius: 50%;
  background: #2f9e55;
  content: '';
}

.facts {
  display: flex;
  gap: 18px;
  overflow-x: auto;
  padding-right: 16px;
  mask-image: linear-gradient(to right, #000 calc(100% - 16px), transparent);
  scrollbar-width: none;
}

.facts button {
  flex: none;
  min-height: var(--target-min);
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 0.875rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.facts .warning::before {
  display: inline-grid;
  place-items: center;
  width: 18px;
  height: 18px;
  margin-right: 7px;
  border-radius: 50%;
  background: #d58a1e;
  color: #1f1a14;
  font-size: 0.75rem;
  font-weight: 700;
  content: '!' / '';
}

.tools {
  display: flex;
  flex: none;
  gap: 8px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.chip[aria-pressed='true'] {
  border-color: var(--color-inverse-bg);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

@media (width < 1500px) {
  .levels .long {
    display: none;
  }

  .levels .short {
    display: inline;
  }
}

/* One row of buttons beside the time slider. */
@media (700px <= width < 1500px) {
  .extra .long {
    display: none;
  }

  .extra .short {
    display: inline;
  }

  .extra .chip {
    padding: 0 13px;
  }

  .time {
    flex-basis: 320px;
  }
}

/* A phone on its side: still one row. */
@media (width >= 700px) and (height < 500px) {
  .extra {
    gap: 6px;
  }

  .extra .chip,
  .levels button {
    padding: 0 9px;
    font-size: 0.875rem;
  }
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

  .time {
    flex: none;
    min-width: 0;
    width: 100%;
    max-width: 520px;
    margin-inline: auto;
  }

  .extra {
    justify-content: center;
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
  /* The hint goes above the joystick. */
  .foot.walk {
    flex-wrap: wrap;
  }

  .hint {
    order: -1;
    flex: 1 0 100%;
    max-width: none;
  }

  .stop,
  .hint + .stop {
    margin-left: auto;
  }

  .levels button {
    font-size: 0.8125rem;
  }

  .long,
  .wide {
    display: none;
  }

  .head {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0 8px;
  }

  .title {
    display: contents;
  }

  .title p,
  /* A second line rather than something that is on but out of sight. */
  .facts {
    grid-column: 1 / -1;
    flex-wrap: wrap;
    gap: 0 18px;
  }

  .tools {
    grid-area: 1 / 2;
  }

  .head h1 {
    overflow-wrap: anywhere;
    font-size: 1.25rem;
    hyphens: auto;
  }

  .tools {
    gap: 6px;
  }

  .chip {
    gap: 6px;
    padding: 0 12px;
    font-size: 0.875rem;
  }

  .short {
    display: inline;
  }
}

@media (width < 400px) {
  .head h1 {
    font-size: 1rem;
  }

  .tools {
    gap: 4px;
  }

  .chip {
    padding: 0 10px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .canvas,
  .label {
    transition: none;
  }
}
</style>
