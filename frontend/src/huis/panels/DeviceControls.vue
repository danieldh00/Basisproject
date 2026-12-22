<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useTemplateRef } from 'vue'

import { modeNames, swatches, type Action, type Wish } from '../model/control'
import type { Device } from '../model/devices'
import { degrees } from '../model/live'
import type { HouseControl } from '../useControl'
import PowerSwitch from './PowerSwitch.vue'

/** The controls of one device: only what it can do, and a question first where a mistake can be dangerous. */
const props = defineProps<{ device: Device; control: HouseControl }>()
const ability = computed(() => props.control.ability(props.device.id))
const busy = computed(() => props.control.busy(props.device.id))
const problem = computed(() => props.control.problem(props.device.id))
const locked = computed(() => !props.control.enabled.value || ability.value?.ready !== true)

/** Waiting for a yes. */
const asked = ref<{ text: string; yes: string; wish: Wish } | null>(null)
const no = useTemplateRef<HTMLButtonElement>('no')
async function act(action: Action, value: Wish['value'], text: string, yes: string): Promise<void> {
  const wish: Wish = { device: props.device.id, action, value }
  if (ability.value?.confirm !== true) {
    void props.control.send(wish)
    return
  }
  asked.value = { text, yes, wish: { ...wish, confirmed: true } }
  await nextTick()
  no.value?.focus()
}
function confirm(): void {
  if (asked.value !== null) void props.control.send(asked.value.wish)
  asked.value = null
}
function toggle(): void {
  const next = ability.value?.on !== true
  void act('power', next, `${props.device.name} ${next ? 'aanzetten' : 'uitzetten'}?`, next ? 'Ja, zet aan' : 'Ja, zet uit')
}

/** Where a slider is while a finger holds it; the lamp only gets the last place. */
const held = ref<{ action: Action; value: number } | null>(null)
function shown(action: Action, now: number | null): number | null {
  if (held.value?.action === action) return held.value.value
  const wish = props.control.wished(props.device.id, action)
  return typeof wish === 'number' ? wish : now
}
const number = (e: Event): number => Number((e.target as HTMLInputElement).value)
function release(action: Action, e: Event): void {
  held.value = null
  void act(action, number(e), '', '')
}

/** A few taps on + are one command. */
const WAIT_MS = 700
const aim = ref<number | null>(null)
let timer: ReturnType<typeof setTimeout> | null = null
const goal = computed(() => aim.value ?? shown('temperature', ability.value?.heating?.goal ?? null))
function step(direction: 1 | -1): void {
  const heating = ability.value?.heating
  if (heating == null || goal.value === null) return
  aim.value = Math.min(heating.max, Math.max(heating.min, Math.round((goal.value + direction * heating.step) * 10) / 10))
  if (timer !== null) clearTimeout(timer)
  timer = setTimeout(flush, WAIT_MS)
}
function flush(): void {
  if (timer !== null) clearTimeout(timer)
  timer = null
  if (aim.value !== null) void act('temperature', aim.value, '', '')
  aim.value = null
}
onBeforeUnmount(flush)
</script>

<template>
  <div
    v-if="ability !== null"
    class="controls"
  >
    <div
      v-if="asked !== null"
      class="ask"
      role="group"
      :aria-label="asked.text"
      @keydown.esc.stop="asked = null"
    >
      <p>{{ asked.text }}</p>
      <button
        ref="no"
        type="button"
        class="btn btn-secondary"
        @click="asked = null"
      >
        Nee
      </button>
      <button
        type="button"
        class="btn btn-primary"
        :disabled="locked"
        @click="confirm"
      >
        {{ asked.yes }}
      </button>
    </div>
    <template v-else>
      <div
        v-if="ability.on !== null"
        class="line"
      >
        <span>{{ ability.on ? 'Aan' : 'Uit' }}</span>
        <PowerSwitch
          :on="ability.on"
          :name="device.name"
          :busy="busy"
          :disabled="locked"
          @toggle="toggle"
        />
      </div>
      <button
        v-if="ability.run"
        type="button"
        class="btn btn-primary wide"
        :disabled="locked || busy"
        @click="act('run', true, `${device.name} nu starten?`, 'Ja, start')"
      >
        Starten
      </button>
      <label
        v-if="ability.brightness !== null"
        class="slide"
      >
        <span>Helderheid</span><output>{{ shown('brightness', ability.brightness) ?? 0 }}%</output>
        <input
          type="range"
          min="1"
          max="100"
          :value="shown('brightness', ability.brightness) ?? 1"
          :disabled="locked"
          @input="(e) => (held = { action: 'brightness', value: number(e) })"
          @change="(e) => release('brightness', e)"
        >
      </label>
      <label
        v-if="ability.warmth !== null"
        class="slide warm"
      >
        <span>Kleur van het wit</span><output>{{ shown('warmth', ability.warmth.value) === null ? '–' : `${shown('warmth', ability.warmth.value)} K` }}</output>
        <input
          type="range"
          step="100"
          :min="ability.warmth.min"
          :max="ability.warmth.max"
          :value="shown('warmth', ability.warmth.value) ?? ability.warmth.min"
          :disabled="locked"
          @input="(e) => (held = { action: 'warmth', value: number(e) })"
          @change="(e) => release('warmth', e)"
        >
      </label>
      <div
        v-if="ability.colour !== null"
        class="swatches"
        role="group"
        aria-label="Kleur"
      >
        <button
          v-for="c in swatches"
          :key="c.name"
          type="button"
          :aria-label="c.name"
          :disabled="locked"
          @click="act('colour', c.value, '', '')"
        >
          <span :style="{ background: `rgb(${c.value.join(' ')})` }" />
        </button>
      </div>
      <template v-if="ability.heating !== null">
        <div class="line heat">
          <button
            type="button"
            aria-label="Kouder"
            :disabled="locked || ability.heating.mode === 'off' || goal === null || goal <= ability.heating.min"
            @click="step(-1)"
          >
            −
          </button>
          <span aria-live="polite"><small>Ingesteld</small>{{ goal === null ? '–' : degrees(goal) }}</span>
          <button
            type="button"
            aria-label="Warmer"
            :disabled="locked || ability.heating.mode === 'off' || goal === null || goal >= ability.heating.max"
            @click="step(1)"
          >
            +
          </button>
        </div>
        <div
          v-if="ability.heating.modes.length > 1"
          class="modes"
          role="group"
          aria-label="Stand van de verwarming"
        >
          <button
            v-for="mode in ability.heating.modes"
            :key="mode"
            type="button"
            :aria-pressed="ability.heating.mode === mode"
            :disabled="locked || busy"
            @click="act('mode', mode, '', '')"
          >
            {{ modeNames[mode] }}
          </button>
        </div>
      </template>
    </template>
    <p
      class="busy"
      role="status"
    >
      {{ busy ? 'Bezig…' : locked ? (control.enabled.value ? 'Nu niet te bedienen: geen verbinding met dit apparaat.' : 'Bedienen kan alleen met live waarden.') : '' }}
    </p>
    <p
      v-if="problem !== null && !busy"
      class="problem"
      role="alert"
    >
      {{ problem }}
    </p>
  </div>
</template>

<style scoped>
.controls {
  display: grid;
  gap: 6px;
  margin-top: 10px;
  padding-top: 8px;
  border-top: 1px solid rgb(var(--ink) / 12%);
}

p {
  margin: 0;
  font-size: 0.875rem;
}

.line {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: var(--target-min);
  font-weight: 600;
}

.wide {
  width: 100%;
}

.slide {
  display: grid;
  grid-template-columns: 1fr auto;
  font-size: 0.875rem;
}

.slide output {
  font-variant-numeric: tabular-nums;
  font-weight: 600;
}

.slide input {
  grid-column: 1 / -1;
  width: 100%;
  height: var(--target-min);
  margin: 0;
  background: none;
  appearance: none;
  cursor: pointer;
}

.slide input::-webkit-slider-runnable-track {
  height: 12px;
  border-radius: 6px;
  background: linear-gradient(90deg, #6d6257, #ffe3ae);
}

.slide input::-moz-range-track {
  height: 12px;
  border-radius: 6px;
  background: linear-gradient(90deg, #6d6257, #ffe3ae);
}

.slide.warm input::-webkit-slider-runnable-track {
  background: linear-gradient(90deg, #ffae55, #fff3e0, #cfe2ff);
}

.slide.warm input::-moz-range-track {
  background: linear-gradient(90deg, #ffae55, #fff3e0, #cfe2ff);
}

.slide input::-webkit-slider-thumb {
  width: 28px;
  height: 28px;
  margin-top: -8px;
  border: 2px solid #4a4038;
  border-radius: 50%;
  background: #fff;
  appearance: none;
}

.slide input::-moz-range-thumb {
  width: 24px;
  height: 24px;
  border: 2px solid #4a4038;
  border-radius: 50%;
  background: #fff;
}

.slide input:disabled {
  opacity: 0.45;
  cursor: default;
}

.swatches {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
}

.swatches button {
  display: grid;
  place-items: center;
  min-height: var(--target-min);
  padding: 0;
  border: 0;
  background: none;
  cursor: pointer;
}

.swatches span {
  width: 32px;
  height: 32px;
  border: 2px solid #fff;
  border-radius: 50%;
  box-shadow: 0 0 0 1px rgb(var(--ink) / 45%);
}

.heat button {
  width: 52px;
  height: 52px;
  border: 1px solid var(--color-border-strong);
  border-radius: 50%;
  background: var(--raised);
  color: var(--color-text);
  font: inherit;
  font-size: 1.5rem;
  cursor: pointer;
}

.heat span {
  font-size: 1.5rem;
  font-variant-numeric: tabular-nums;
  text-align: center;
}

.heat small {
  display: block;
  color: var(--color-text-muted);
  font-size: 0.75rem;
  font-weight: 400;
}

.modes {
  display: grid;
  grid-auto-columns: 1fr;
  grid-auto-flow: column;
  gap: 6px;
}

.modes button {
  min-height: var(--target-min);
  border: 1px solid var(--color-border-strong);
  border-radius: 22px;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
}

.modes button[aria-pressed='true'] {
  border-color: var(--color-inverse-bg);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

button:disabled {
  opacity: 0.45;
  cursor: default;
}

.ask {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.ask p {
  grid-column: 1 / -1;
  font-weight: 600;
}

.busy {
  color: var(--color-text-muted);
}

.busy:empty {
  display: none;
}

.problem {
  padding: 8px 12px;
  border-radius: 12px;
  background: var(--warm);
}
</style>
