<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { fetchRecipe, heatSourceLabels, startCookTimer, stopCookTimer } from '@/api/recipes'

import { clientFor } from '../client'
import { beginCook, endCook } from '../recipes/cookSession'
import { useLive } from '../live'
import { artUrl, sceneFor } from '../recipes/scenes'
import { factor, formatAmount, formatClock, ingredientAmount, scaledSeconds } from '../recipes/scale'

/**
 * Cook view (ADR 0054): one step at a time, large, with the heat level and a timer, a "ready when" cue and the next
 * step as a preview so you can prepare. The amount (`n`) and the step (`s`) live in the address, so a reload or a
 * return from another app lands on the same spot. A timer keeps running when you go to the next step, and the screen
 * stays awake while this view is open.
 */
const props = defineProps<{ id: string }>()
const route = useRoute()
const router = useRouter()
const client = clientFor('recipes')
const recipe = useLive(() => fetchRecipe(props.id, client), 5 * 60_000)

// The session (ADR 0060) keeps the step and the timers when you leave this view; leaving does not stop anything.
const session = beginCook(props.id, Number.isFinite(Number(route.query.n)) && Number(route.query.n) > 0 ? Number(route.query.n) : null)
const timers = session.timers

const stepCount = computed(() => recipe.data.value?.steps.length ?? 0)
const index = computed(() => {
  const value = Number(route.query.s)
  return Number.isInteger(value) && value >= 0 ? Math.min(value, Math.max(0, stepCount.value - 1)) : 0
})
const scaleFactor = computed(() => {
  const loaded = recipe.data.value
  const n = Number(route.query.n)
  return loaded === null || !Number.isFinite(n) || n <= 0 ? 1 : factor(n, loaded.scale_amount)
})

const step = computed(() => recipe.data.value?.steps[index.value] ?? null)
const next = computed(() => recipe.data.value?.steps[index.value + 1] ?? null)
/** Ingredient lines that belong to a step, with the amount for the chosen quantity. */
/** A recipe delivered before ingredients had a step: a line belongs to the steps that name it (the whole name or its first word). */
function mentionedIn(name: string, body: string): boolean {
  const lower = name.toLowerCase()
  const first = lower.split(/\s+/)[0] ?? ''
  return body.includes(lower) || (first.length >= 4 && body.includes(first.slice(0, Math.max(4, first.length - 1))))
}

function ingredientsOf(position: number | undefined): { name: string; amount: string }[] {
  const lines = recipe.data.value?.ingredients ?? []
  const linked = lines.some((line) => line.step !== null)
  const body = (recipe.data.value?.steps.find((candidate) => candidate.position === position)?.body ?? '').toLowerCase()
  return lines
    .filter((line) => (linked ? line.step === position : mentionedIn(line.name, body)))
    .map((line) => ({ name: line.name, amount: line.quantity === null ? 'naar smaak' : ingredientAmount(line, scaleFactor.value) }))
}
const needed = computed(() => ingredientsOf(step.value?.position))
const neededNext = computed(() => ingredientsOf(next.value?.position))
const isLast = computed(() => stepCount.value > 0 && index.value >= stepCount.value - 1)

/** Seconds of a step: scaled when the step says its time grows with the amount. */
function secondsOf(candidate: { timer_seconds: number | null; timer_scales: boolean }): number | null {
  if (candidate.timer_seconds === null) return null
  return candidate.timer_scales ? scaledSeconds(candidate.timer_seconds, scaleFactor.value) : candidate.timer_seconds
}

// Back from another screen without a step in the address: pick up where you were, with the amount you chose.
if (route.query.s === undefined && (session.step > 0 || (route.query.n === undefined && session.amount !== null))) void router.replace({ query: { ...route.query, s: String(session.step), ...(route.query.n === undefined && session.amount !== null ? { n: String(session.amount) } : {}) } })
watch(index, (value) => {
  session.step = value
})
watch(
  () => recipe.data.value?.title,
  (title) => {
    if (title !== undefined) session.title = title
  },
  { immediate: true },
)

function finish(): void {
  endCook()
}

function go(target: number): void {
  void router.replace({ query: { ...route.query, s: String(target) } })
}

/**
 * The picture of the step: one of the app's own when the words of the step fit one (ADR 0106), else the drawing that came
 * with the recipe. Scripts never run in an <img>, and the server cleaned the drawing as well.
 */
const picture = computed(() => {
  if (recipe.data.value === null || step.value === null) return null
  const scene = sceneFor(recipe.data.value, step.value.body)
  const own = scene === null ? null : artUrl(`step-${scene}`)
  const svg = step.value.illustration_svg
  return own ?? (svg === null ? null : `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`)
})

// Timers: one per step, an end time in the clock of the device, so they keep running while you move on (and in the session).
const now = ref(Date.now())
let ticker: ReturnType<typeof setInterval> | null = null

function remaining(position: number, total: number): number {
  const timer = timers[position]
  if (timer === undefined) return total
  if (timer.endsAt !== null) return Math.max(0, Math.ceil((timer.endsAt - now.value) / 1000))
  return timer.left ?? total
}

/** The push when a timer ends is best effort: without it the timer in this view still works. */
function planPush(position: number, seconds: number): void {
  const amount = Number(route.query.n)
  void startCookTimer({ recipeId: props.id, position, seconds, amount: Number.isFinite(amount) && amount > 0 ? amount : null }, client).catch(() => undefined)
}
function cancelPush(position: number): void {
  void stopCookTimer({ recipeId: props.id, position }, client).catch(() => undefined)
}

function toggleTimer(position: number, total: number): void {
  const left = remaining(position, total)
  const timer = timers[position]
  if (timer?.endsAt != null) {
    timers[position] = { endsAt: null, left }
    cancelPush(position)
  } else {
    const seconds = left === 0 ? total : left
    timers[position] = { endsAt: Date.now() + seconds * 1000, left: null }
    planPush(position, seconds)
  }
}

function resetTimer(position: number): void {
  Reflect.deleteProperty(timers, position)
  cancelPush(position)
}

const running = computed(() =>
  (recipe.data.value?.steps ?? [])
    .filter((candidate) => timers[candidate.position]?.endsAt != null && candidate.position !== step.value?.position)
    .map((candidate) => ({ position: candidate.position, left: remaining(candidate.position, secondsOf(candidate) ?? 0) })),
)

watch(now, () => {
  for (const timer of Object.values(timers)) {
    if (timer.endsAt !== null && timer.endsAt <= now.value && timer.alarmed !== true) {
      timer.alarmed = true
      if ('vibrate' in navigator) navigator.vibrate([300, 150, 300, 150, 600])
    }
  }
})

// Keep the screen awake while cooking.
let wake: WakeLockSentinel | null = null
let left = false
async function keepAwake(): Promise<void> {
  try {
    if (!('wakeLock' in navigator) || document.visibilityState !== 'visible') return
    const lock = await navigator.wakeLock.request('screen')
    // The view closed while the browser was still answering: do not keep the screen on for nothing.
    if (left) void lock.release()
    else wake = lock
  } catch {
    wake = null // not allowed (low battery, unsupported): the view works without
  }
}
const onVisible = (): void => {
  void keepAwake()
}

onMounted(() => {
  ticker = setInterval(() => {
    now.value = Date.now()
  }, 500)
  void keepAwake()
  document.addEventListener('visibilitychange', onVisible)
})
onBeforeUnmount(() => {
  if (ticker !== null) clearInterval(ticker)
  document.removeEventListener('visibilitychange', onVisible)
  left = true
  void wake?.release()
})
</script>

<template>
  <main class="page wide with-actionbar cook">
    <p
      v-if="recipe.error.value && recipe.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ recipe.error.value }}
    </p>
    <p
      v-else-if="recipe.data.value === null || step === null"
      class="hint"
    >
      Laden…
    </p>
    <template v-else>
      <div
        class="progress"
        role="progressbar"
        :aria-valuenow="index + 1"
        aria-valuemin="1"
        :aria-valuemax="stepCount"
        :aria-label="`Stap ${index + 1} van ${stepCount}`"
      >
        <span :style="{ width: `${((index + 1) / stepCount) * 100}%` }" />
      </div>
      <p class="hint">
        {{ recipe.data.value.title }} · stap {{ index + 1 }} van {{ stepCount }}<template v-if="scaleFactor !== 1">
          · {{ formatAmount(recipe.data.value.scale_by, Number(route.query.n)) }}
        </template>
      </p>

      <div class="side now">
        <img
          v-if="picture !== null"
          class="picture"
          :src="picture"
          alt=""
        >
        <p class="body">
          {{ step.body }}
        </p>
      </div>
      <div class="side">
        <section
          v-if="needed.length > 0"
          class="card needed"
          aria-label="Nodig voor deze stap"
        >
          <span class="hint">Nodig voor deze stap</span>
          <ul>
            <li
              v-for="line in needed"
              :key="line.name"
            >
              <span>{{ line.name }}</span>
              <strong>{{ line.amount }}</strong>
            </li>
          </ul>
        </section>

        <div
          v-if="step.heat_level !== null || step.temperature_c !== null"
          class="card heat"
        >
          <div class="line">
            <strong>{{ recipe.data.value.heat_source !== null ? heatSourceLabels[recipe.data.value.heat_source] : 'Warmte' }}</strong>
            <span
              v-if="step.heat_level !== null"
              class="pill hot"
            >Stand {{ step.heat_level }}<template v-if="recipe.data.value.heat_source === 'ceramic'"> van 9</template></span>
            <span
              v-else-if="step.temperature_c !== null"
              class="pill hot"
            >{{ step.temperature_c }} °C</span>
          </div>
          <div
            v-if="step.heat_level !== null"
            class="bar"
            aria-hidden="true"
          >
            <span
              v-for="level in 9"
              :key="level"
              :class="{ on: level <= step.heat_level }"
            />
          </div>
        </div>

        <div
          v-if="secondsOf(step) !== null"
          class="card timer"
        >
          <div>
            <span class="hint">Timer</span>
            <output
              class="clock"
              :class="{ done: remaining(step.position, secondsOf(step) ?? 0) === 0 }"
            >{{ formatClock(remaining(step.position, secondsOf(step) ?? 0)) }}</output>
          </div>
          <div class="buttons">
            <button
              type="button"
              class="btn primary"
              @click="toggleTimer(step.position, secondsOf(step) ?? 0)"
            >
              {{ timers[step.position]?.endsAt != null ? 'Pauze' : remaining(step.position, secondsOf(step) ?? 0) === 0 ? 'Opnieuw' : 'Start' }}
            </button>
            <button
              v-if="timers[step.position] !== undefined"
              type="button"
              class="btn"
              @click="resetTimer(step.position)"
            >
              Reset
            </button>
          </div>
        </div>

        <div
          v-if="step.done_when"
          class="card cue"
        >
          <strong>Klaar als</strong>
          <p>{{ step.done_when }}</p>
        </div>

        <div
          v-for="item in running"
          :key="item.position"
          class="notice"
          role="status"
        >
          Timer stap {{ item.position }}: {{ item.left === 0 ? 'klaar!' : formatClock(item.left) }}
        </div>

        <section
          v-if="next !== null"
          class="card soon"
          aria-label="Straks"
        >
          <span class="hint">Straks · stap {{ index + 2 }}</span>
          <p>{{ next.body }}</p>
          <p
            v-if="neededNext.length > 0"
            class="hint"
          >
            Nodig: {{ neededNext.map((line) => `${line.name} ${line.amount}`).join(', ') }}
          </p>
          <p
            v-if="next.heat_level !== null || next.temperature_c !== null || secondsOf(next) !== null"
            class="hint"
          >
            <template v-if="next.heat_level !== null">
              Stand {{ next.heat_level }}
            </template>
            <template v-else-if="next.temperature_c !== null">
              {{ next.temperature_c }} °C
            </template>
            <template v-if="secondsOf(next) !== null">
              · {{ formatClock(secondsOf(next) ?? 0) }}
            </template>
          </p>
        </section>
      </div>
      <div class="actionbar">
        <button
          type="button"
          class="btn grow"
          :disabled="index === 0"
          @click="go(index - 1)"
        >
          Vorige
        </button>
        <button
          v-if="!isLast"
          type="button"
          class="btn primary grow"
          @click="go(index + 1)"
        >
          Volgende
        </button>
        <RouterLink
          v-else
          :to="{ name: 'recipe', params: { id }, query: { n: route.query.n } }"
          class="btn primary grow"
          @click="finish"
        >
          Klaar
        </RouterLink>
      </div>
    </template>
  </main>
</template>

<style scoped>
/* On a phone the two halves are one column; the order is the same. */
.side {
  display: contents;
}

.progress {
  height: 6px;
  border-radius: 3px;
  background: var(--color-border);
}

.progress span {
  display: block;
  height: 100%;
  border-radius: 3px;
  background: var(--color-accent);
}

.picture {
  display: block;
  width: 100%;
  max-height: 200px;
  aspect-ratio: 2;
  object-fit: cover;
  border-radius: var(--radius-sm);
  background: var(--tone-orange-bg);
}

.body {
  font-size: var(--text-xl);
  font-weight: 600;
  line-height: 1.3;
}

.line {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.pill.hot {
  background: var(--color-fill);
  color: var(--color-fill-text);
  font-weight: 600;
}

.bar {
  display: grid;
  grid-template-columns: repeat(9, minmax(0, 1fr));
  gap: 4px;
  margin-top: 10px;
}

.bar span {
  height: 10px;
  border-radius: 3px;
  background: var(--color-border);
}

.bar span.on {
  background: var(--color-accent);
}

.timer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.timer .hint {
  display: block;
}

.clock {
  display: block;
  font-size: var(--text-3xl);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.clock.done {
  color: var(--color-accent);
}

.buttons {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.needed ul {
  display: flex;
  flex-direction: column;
  margin: 4px 0 0;
  padding: 0;
  list-style: none;
}

.needed li {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  min-height: 36px;
  align-items: center;
  border-bottom: 1px solid var(--color-border);
}

.needed li:last-child {
  border-bottom: 0;
}

.cue {
  background: var(--tone-orange-bg);
  border-color: var(--color-highlight);
}

.soon {
  border-style: dashed;
  background: transparent;
}

.grow {
  flex: 1 1 0;
}

/* A tablet stands further away on the worktop: the step large on the left, everything you need for it on the right. */
@media (width >= 744px) and (height >= 600px) {
  .cook {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 14px 28px;
  }

  .progress,
  .cook > .hint {
    grid-column: 1 / -1;
  }

  .side {
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .now {
    position: sticky;
    top: calc(var(--header-h) + var(--safe-top) + 16px);
    gap: 20px;
  }

  .picture {
    max-height: 42vh;
  }

  .body {
    font-size: var(--text-3xl);
  }

  .needed,
  .cue,
  .soon {
    font-size: var(--text-lg);
  }

  .needed li {
    min-height: 46px;
  }

  .clock {
    font-size: var(--text-4xl);
    line-height: 1.1;
  }

  .buttons .btn {
    min-width: 130px;
  }

  .cook .btn {
    min-height: 56px;
    font-size: var(--text-lg);
  }
}
</style>
