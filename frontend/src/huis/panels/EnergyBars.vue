<script setup lang="ts">
import { computed, ref } from 'vue'

import type { Bar } from '../model/history'
import { kwh } from '../model/live'

/** Use per hour, day or month: above the line own sun and grid together, below the line what went back to the grid. */
const props = defineProps<{ bars: Bar[]; busy?: boolean }>()
const chosen = ref<number | null>(null)

const W = 300
const TOP = 6
const PLOT = 122
const known = (n: number | null): number => n ?? 0
const highest = computed(() => Math.max(0.05, ...props.bars.map((b) => known(b.fromSun) + known(b.fromGrid))))
const lowest = computed(() => Math.max(0, ...props.bars.map((b) => known(b.toGrid))))
const slot = computed(() => W / Math.max(1, props.bars.length))
/** One scale for both directions; the line sits where both fit. */
const perKwh = computed(() => PLOT / (highest.value + lowest.value))
const zero = computed(() => TOP + highest.value * perKwh.value)
const shapes = computed(() =>
  props.bars.map((bar, i) => {
    const width = Math.min(18, slot.value - 2)
    const x = i * slot.value + (slot.value - width) / 2
    const high = (n: number | null): number => known(n) * perKwh.value
    const grid = high(bar.fromGrid)
    const sun = high(bar.fromSun)
    const gap = grid > 1 && sun > 1 ? 1.5 : 0
    return { bar, i, x, width, grid, sun, gap, back: high(bar.toGrid), missing: bar.fromGrid === null && bar.fromSun === null }
  }),
)
const readout = computed(() => (chosen.value === null ? null : (props.bars[chosen.value] ?? null)))
const has = (key: 'fromSun' | 'fromGrid' | 'toGrid'): boolean => props.bars.some((b) => known(b[key]) > 0.004)

function step(by: number): void {
  const next = (chosen.value ?? (by > 0 ? -1 : props.bars.length)) + by
  chosen.value = Math.max(0, Math.min(props.bars.length - 1, next))
}
/** Rounded only at the end that carries the value. */
function column(x: number, y: number, w: number, h: number, end: 'up' | 'down' | 'none'): string {
  const r = end === 'none' ? 0 : Math.min(3, h, w / 2)
  const path = (...parts: (string | number)[]): string => parts.join(' ')
  if (end === 'down') return path('M', x, y, 'h', w, 'v', h - r, 'q', 0, r, -r, r, 'h', -(w - 2 * r), 'q', -r, 0, -r, -r, 'z')
  return path('M', x, y + h, 'v', -(h - r), 'q', 0, -r, r, -r, 'h', w - 2 * r, 'q', r, 0, r, r, 'v', h - r, 'z')
}
</script>

<template>
  <figure :class="{ busy }">
    <svg
      data-layout-ignore
      :viewBox="`0 0 ${W} ${TOP + PLOT + 16}`"
      role="group"
      aria-label="Stroom per stap. Loop met de pijltjestoetsen door de staven."
      tabindex="0"
      @pointerleave="chosen = null"
      @keydown.left.prevent.stop="step(-1)"
      @keydown.right.prevent.stop="step(1)"
      @blur="chosen = null"
    >
      <line
        x1="0"
        :x2="W"
        :y1="zero"
        :y2="zero"
        class="axis"
      />
      <g
        v-for="s in shapes"
        :key="s.bar.start"
        :class="{ dim: chosen !== null && chosen !== s.i }"
      >
        <path
          v-if="s.sun > 0.3"
          :d="column(s.x, zero - s.sun, s.width, s.sun, s.grid > 0.3 ? 'none' : 'up')"
          class="sun"
        />
        <path
          v-if="s.grid > 0.3"
          :d="column(s.x, zero - s.sun - s.gap - s.grid, s.width, s.grid, 'up')"
          class="grid"
        />
        <path
          v-if="s.back > 0.3"
          :d="column(s.x, zero + 1.5, s.width, s.back, 'down')"
          class="back"
        />
        <text
          v-if="s.bar.tick !== ''"
          :x="s.x + s.width / 2"
          :y="TOP + PLOT + 13"
        >{{ s.bar.tick }}</text>
        <rect
          :x="s.i * slot"
          y="0"
          :width="slot"
          :height="TOP + PLOT"
          class="hit"
          @pointerenter="chosen = s.i"
          @pointerdown="chosen = s.i"
        />
      </g>
    </svg>
    <figcaption aria-live="polite">
      <template v-if="readout !== null">
        <b>{{ readout.title }}</b>
        <span v-if="readout.fromSun === null && readout.fromGrid === null">Geen meting</span>
        <template v-else>
          <span v-if="readout.fromSun !== null && has('fromSun')"><i class="sun" />{{ kwh(readout.fromSun) }}</span>
          <span v-if="readout.fromGrid !== null"><i class="grid" />{{ kwh(readout.fromGrid) }}</span>
          <span v-if="readout.toGrid !== null && has('toGrid')"><i class="back" />{{ kwh(readout.toGrid) }}</span>
        </template>
      </template>
      <template v-else>
        <span v-if="has('fromSun')"><i class="sun" />Eigen zon</span>
        <span><i class="grid" />Van het net</span>
        <span v-if="has('toGrid')"><i class="back" />Teruggeleverd</span>
      </template>
    </figcaption>
  </figure>
</template>

<style scoped>
figure {
  margin: 8px 0 0;
  transition: opacity 160ms;
}

figure.busy {
  opacity: 0.45;
}

svg {
  display: block;
  width: 100%;
  touch-action: pan-y;
}

svg:focus-visible {
  outline: 2px solid var(--color-accent);
  outline-offset: 3px;
  border-radius: 6px;
}

.axis {
  stroke: rgb(var(--ink) / 28%);
}

text {
  fill: var(--color-text-muted);
  font-size: 10px;
  text-anchor: middle;
}

path.sun {
  fill: #c98500;
}

path.grid {
  fill: #2a78d6;
}

path.back {
  fill: #e6bf73;
}

.dim path {
  opacity: 0.4;
}

.hit {
  fill: transparent;
}

figcaption {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 12px;
  min-height: 2.6em;
  font-size: 0.8125rem;
  line-height: 1.3;
}

figcaption b {
  flex-basis: 100%;
}

figcaption span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

i {
  width: 10px;
  height: 10px;
  border-radius: 3px;
}

i.sun {
  background: #c98500;
}

i.grid {
  background: #2a78d6;
}

i.back {
  background: #e6bf73;
}
</style>
