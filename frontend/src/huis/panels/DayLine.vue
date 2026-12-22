<script setup lang="ts">
import { computed, ref } from 'vue'

import type { HouseHistory } from '@/api/house'

import { time } from '../model/live'

/** One line over the last 24 hours. A gap in the measurement stays a gap in the line. */
const props = defineProps<{ rows: HouseHistory['series'][string]; start: string; end: string; format: (value: number) => string; name: string; fromZero?: boolean }>()
const W = 300
const H = 84
const at = ref<number | null>(null)

const points = computed(() => props.rows.flatMap((r) => (r.mean === null ? [] : [{ t: r.start, v: r.mean }])))
const scale = computed(() => {
  const values = points.value.map((p) => p.v)
  const high = Math.max(...values)
  const low = props.fromZero ? 0 : Math.min(...values)
  const room = Math.max(high - low, props.fromZero ? 1 : 1.5)
  const from = Date.parse(props.start) / 1000
  const to = Date.parse(props.end) / 1000
  return { x: (t: number) => ((t - from) / (to - from)) * W, y: (v: number) => H - ((v - low) / room) * (H - 8), high, from, to }
})
/** Pieces without a gap; a step is five minutes. */
const pieces = computed(() => {
  const result: { t: number; v: number }[][] = []
  for (const p of points.value) {
    const piece = result[result.length - 1]
    const before = piece?.[piece.length - 1]
    if (piece !== undefined && before !== undefined && p.t - before.t <= 900) piece.push(p)
    else result.push([p])
  }
  return result.map((piece) => {
    const line = piece.map((p) => `${scale.value.x(p.t).toFixed(1)} ${scale.value.y(p.v).toFixed(1)}`).join('L')
    const [first, last] = [piece[0]?.t ?? 0, piece[piece.length - 1]?.t ?? 0]
    return { line: `M${line}`, area: ['M', scale.value.x(first).toFixed(1), H, 'L', line, 'L', scale.value.x(last).toFixed(1), H, 'z'].join(' ') }
  })
})
const chosen = computed(() => (at.value === null ? null : (points.value[at.value] ?? null)))

function find(e: PointerEvent): void {
  if (!(e.currentTarget instanceof Element)) return
  const box = e.currentTarget.getBoundingClientRect()
  const t = scale.value.from + ((e.clientX - box.left) / box.width) * (scale.value.to - scale.value.from)
  at.value = points.value.reduce((best, p, i) => (Math.abs(p.t - t) < Math.abs((points.value[best]?.t ?? 0) - t) ? i : best), 0)
}
function step(by: number): void {
  at.value = Math.max(0, Math.min(points.value.length - 1, (at.value ?? points.value.length) + by))
}
const stamp = (t: number): string => time(new Date(t * 1000).toISOString())
</script>

<template>
  <p v-if="points.length === 0">
    Geen metingen in de laatste 24 uur.
  </p>
  <figure v-else>
    <figcaption aria-live="polite">
      <template v-if="chosen !== null">
        <b>{{ format(chosen.v) }}</b> om {{ stamp(chosen.t) }}
      </template>
      <template v-else>
        {{ name }}, laatste 24 uur. Hoogste gemiddelde {{ format(scale.high) }}.
      </template>
    </figcaption>
    <svg
      data-layout-ignore
      :viewBox="`0 0 ${W} ${H + 14}`"
      role="group"
      :aria-label="`${name}, laatste 24 uur. Loop met de pijltjestoetsen door de metingen.`"
      tabindex="0"
      @pointermove="find"
      @pointerdown="find"
      @pointerleave="at = null"
      @keydown.left.prevent.stop="step(-6)"
      @keydown.right.prevent.stop="step(6)"
      @blur="at = null"
    >
      <line
        x1="0"
        :x2="W"
        :y1="H"
        :y2="H"
        class="axis"
      />
      <g
        v-for="(piece, i) in pieces"
        :key="i"
      >
        <path
          v-if="fromZero"
          :d="piece.area"
          class="area"
        />
        <path
          :d="piece.line"
          class="line"
        />
      </g>
      <g v-if="chosen !== null">
        <line
          :x1="scale.x(chosen.t)"
          :x2="scale.x(chosen.t)"
          y1="0"
          :y2="H"
          class="axis"
        />
        <circle
          :cx="scale.x(chosen.t)"
          :cy="scale.y(chosen.v)"
          r="4"
        />
      </g>
      <text
        x="0"
        :y="H + 12"
      >{{ time(start) }}</text>
      <text
        :x="W"
        :y="H + 12"
        class="end"
      >nu</text>
    </svg>
  </figure>
</template>

<style scoped>
figure {
  margin: 12px 0 0;
}

figcaption {
  min-height: 1.5em;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

figcaption b {
  color: var(--color-text);
}

svg {
  display: block;
  overflow: visible;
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

.line {
  fill: none;
  stroke: #54483c;
  stroke-width: 2;
  stroke-linejoin: round;
}

.area {
  fill: rgb(var(--ink) / 14%);
}

circle {
  fill: var(--line);
  stroke: #fff;
  stroke-width: 2;
}

text {
  fill: var(--color-text-muted);
  font-size: 10px;
}

.end {
  text-anchor: end;
}
</style>
