<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'

import { periodName, stepDate } from '../model/history'
import { boundsOf, labelNames } from '../model/moment'
import { MIDDLE, sunAt, type Place } from '../model/sky'
import type { Moment } from '../useMoment'

/**
 * The day as the path of the sun: grab the sun and drag it to another time. Only looks: it never controls a device, and
 * one tap brings back the present.
 */
const props = defineProps<{ moment: Moment; place?: Place | undefined; note?: string | null }>()

const [WIDTH, HEIGHT, PAD] = [400, 74, 16]
const STEP_MS = 5 * 60_000
const track = useTemplateRef<SVGSVGElement>('track')
const held = ref(false)
const clock = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', hour: '2-digit', minute: '2-digit' })

const bounds = computed(() => boundsOf(props.moment.date.value))
const height = (at: number): number => sunAt(at, props.place ?? MIDDLE).elevation
/** The highest and lowest point fill the picture, in winter as in summer. */
const peak = computed(() => {
  const [from, to] = bounds.value
  const all = Array.from({ length: 25 }, (_, i) => height(from + ((to - from) * i) / 24))
  return { high: Math.max(1, ...all), low: Math.min(-1, ...all) }
})
const y = (elevation: number): number => (elevation > 0 ? 45 - (elevation / peak.value.high) * 33 : 45 + (elevation / peak.value.low) * 13)
const x = (at: number): number => PAD + ((at - bounds.value[0]) / (bounds.value[1] - bounds.value[0])) * (WIDTH - 2 * PAD)
const path = computed(() => {
  const [from, to] = bounds.value
  return Array.from({ length: 49 }, (_, i) => from + ((to - from) * i) / 48).map((at, i) => `${i === 0 ? 'M' : 'L'}${x(at).toFixed(1)} ${y(height(at)).toFixed(1)}`).join('')
})
const spot = computed(() => ({ x: x(props.moment.at.value), y: y(height(props.moment.at.value)), up: height(props.moment.at.value) > -1 }))
/** Where the present is on this day: all of the past, or nothing of a coming day. */
const present = computed(() => Math.min(WIDTH - PAD, Math.max(PAD, x(props.moment.now.value))))
const isToday = computed(() => props.moment.date.value === props.moment.today.value)
const day = computed(() => {
  const { date, today } = props.moment
  return date.value === stepDate(today.value, 'day', 1) ? 'Morgen' : periodName(date.value, 'day', today.value)
})
const time = computed(() => clock.format(props.moment.at.value))
const spoken = computed(() => `${day.value} ${time.value}, ${labelNames[props.moment.label.value]}`)

function set(at: number): void {
  const [from, to] = bounds.value
  props.moment.go(Math.min(to - STEP_MS, Math.max(from, Math.round(at / STEP_MS) * STEP_MS)))
}
function follow(e: PointerEvent): void {
  const box = track.value?.getBoundingClientRect()
  if (box === undefined || box.width === 0) return
  const [from, to] = bounds.value
  const along = (((e.clientX - box.left) / box.width) * WIDTH - PAD) / (WIDTH - 2 * PAD)
  set(from + along * (to - from))
}
function down(e: PointerEvent): void {
  held.value = true
  track.value?.setPointerCapture(e.pointerId)
  follow(e)
}
function move(e: PointerEvent): void {
  if (held.value) follow(e)
}
const steps: Record<string, number> = { ArrowLeft: -15, ArrowDown: -15, ArrowRight: 15, ArrowUp: 15, PageDown: -60, PageUp: 60 }
function key(e: KeyboardEvent): void {
  const by = steps[e.key]
  if (e.key === 'Home') set(bounds.value[0])
  else if (e.key === 'End') set(bounds.value[1])
  else if (e.key === 'Escape' && !props.moment.live.value) props.moment.back()
  else if (by !== undefined) set(props.moment.at.value + by * 60_000)
  else return
  e.preventDefault()
  e.stopPropagation()
}
</script>

<template>
  <section
    class="day"
    aria-label="Tijd en dag"
  >
    <div class="top">
      <button
        type="button"
        class="arrow"
        aria-label="Vorige dag"
        @click="moment.goDay(stepDate(moment.date.value, 'day', -1))"
      >
        ‹
      </button>
      <p>
        <b>{{ day }} {{ time }}</b>
        <span
          class="tag"
          :class="moment.label.value"
        >{{ labelNames[moment.label.value] }}</span>
      </p>
      <button
        type="button"
        class="arrow"
        aria-label="Volgende dag"
        :disabled="moment.date.value >= moment.last.value"
        @click="moment.goDay(stepDate(moment.date.value, 'day', 1))"
      >
        ›
      </button>
    </div>
    <svg
      ref="track"
      data-layout-ignore
      :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
      :class="{ held }"
      role="slider"
      tabindex="0"
      aria-label="Tijd op de dag"
      aria-valuemin="0"
      aria-valuemax="1440"
      :aria-valuenow="Math.round((moment.at.value - bounds[0]) / 60000)"
      :aria-valuetext="spoken"
      @mousedown.prevent
      @pointerdown="down"
      @pointermove="move"
      @pointerup="held = false"
      @pointercancel="held = false"
      @keydown="key"
    >
      <defs>
        <clipPath id="day-past"><rect
          x="0"
          y="0"
          :width="present"
          :height="HEIGHT"
        /></clipPath>
        <clipPath id="day-up"><rect
          x="0"
          y="0"
          :width="WIDTH"
          :height="y(0)"
        /></clipPath>
      </defs>
      <line
        class="horizon"
        :x1="PAD"
        :x2="WIDTH - PAD"
        :y1="y(0)"
        :y2="y(0)"
      />
      <path
        class="coming"
        :d="path"
      />
      <g clip-path="url(#day-past)">
        <path
          class="gone"
          :d="path"
        />
        <path
          class="gone sun"
          :d="path"
          clip-path="url(#day-up)"
        />
      </g>
      <line
        v-if="isToday && !moment.live.value"
        class="now"
        :x1="present"
        :x2="present"
        y1="12"
        :y2="HEIGHT - 14"
      />
      <text
        v-for="h in [0, 6, 12, 18, 24]"
        :key="h"
        :x="PAD + (h / 24) * (WIDTH - 2 * PAD)"
        :y="HEIGHT - 1"
      >{{ h }}</text>
      <g
        class="body"
        :class="{ moon: !spot.up }"
        :transform="`translate(${spot.x.toFixed(1)} ${spot.y.toFixed(1)})`"
      >
        <circle
          class="halo"
          r="15"
        />
        <circle
          v-if="spot.up"
          class="disc"
          r="8"
        />
        <path
          v-else
          class="disc"
          d="M3 -8.5A8.5 8.5 0 1 0 8.5 3A7 7 0 0 1 3 -8.5z"
        />
      </g>
    </svg>
    <div
      v-if="!moment.live.value || note"
      class="foot"
    >
      <span>{{ note ?? 'Niet live: bedienen kan nu niet.' }}</span>
      <button
        v-if="!moment.live.value"
        type="button"
        class="back"
        @click="moment.back()"
      >
        Terug naar live
      </button>
    </div>
  </section>
</template>

<style scoped>
.day {
  display: flex;
  flex-direction: column;
  min-width: 0;
  padding: 2px 8px 8px;
  border-radius: 22px;
}

p {
  margin: 0;
}

.top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 4px;
}

.top p {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 2px 8px;
  font-size: 0.9375rem;
  font-variant-numeric: tabular-nums;
}

.arrow {
  width: var(--target-min);
  height: 40px;
  border: 0;
  background: none;
  color: inherit;
  font-size: 1.5rem;
  line-height: 1;
  cursor: pointer;
}

.arrow:disabled {
  opacity: 0.25;
  cursor: default;
}

.tag {
  padding: 1px 9px;
  border-radius: 10px;
  background: rgb(var(--ink) / 10%);
  font-size: 0.75rem;
  font-weight: 600;
}

.tag.live {
  background: #23713e;
  color: #fff;
}

.tag.forecast {
  background: var(--rain);
  color: var(--color-inverse-text);
}

svg {
  display: block;
  width: 100%;
  touch-action: none;
  cursor: grab;
}

svg:focus-visible {
  border-radius: 12px;
  outline-offset: -2px;
}

svg.held {
  cursor: grabbing;
}

.horizon {
  stroke: rgb(var(--ink) / 22%);
}

.coming,
.gone {
  fill: none;
  stroke-linecap: round;
  stroke-width: 2.5;
}

.coming {
  stroke: rgb(var(--ink) / 30%);
  stroke-dasharray: 1 6;
}

.gone {
  stroke: rgb(110 135 185);
}

.gone.sun {
  stroke: #d2911c;
}

.now {
  stroke: #2f9e55;
  stroke-width: 2;
}

text {
  fill: var(--color-text-muted);
  font-size: 11px;
  text-anchor: middle;
}

.halo {
  fill: rgb(240 170 50 / 25%);
}

.disc {
  fill: #eea11d;
  stroke: #fff;
  stroke-width: 1.5;
}

.moon .halo {
  fill: rgb(150 180 240 / 25%);
}

.moon .disc {
  fill: #dfe8fb;
  stroke: #6d83b3;
}

.foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 4px 4px 0 8px;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.back {
  flex: none;
  min-height: 40px;
  padding: 0 14px;
  border: 0;
  border-radius: 20px;
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}
</style>
