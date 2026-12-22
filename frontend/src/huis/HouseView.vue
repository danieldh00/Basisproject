<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { houseErrorLabel } from '@/api/house'

import { useHouseLive } from './useHouseLive'

/**
 * Test page of the live house (ADR 0077, step 2 of 6): proves that signing in and one live value work inside Home
 * Assistant, on every device. The 3D house replaces it in the next steps.
 */
const { data, error } = useHouseLive()

const number = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 })
const clock = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', hour: '2-digit', minute: '2-digit', second: '2-digit' })

const value = computed(() => data.value?.value ?? null)
const available = computed(() => value.value !== null && !['unavailable', 'unknown'].includes(value.value.state))
const shown = computed(() => {
  if (value.value === null) return ''
  if (!available.value) return 'Niet beschikbaar'
  const state = value.value.state
  const parsed = Number(state)
  return state.trim() !== '' && Number.isFinite(parsed) ? number.format(parsed) : state
})
const live = computed(() => data.value?.live === true && available.value)
const problem = computed(() => error.value ?? houseErrorLabel(data.value?.error ?? null))

const framed = window.self !== window.top
const size = ref('')
function measure(): void {
  size.value = `${String(window.innerWidth)} × ${String(window.innerHeight)}`
}
onMounted(() => {
  measure()
  window.addEventListener('resize', measure)
})
onBeforeUnmount(() => {
  window.removeEventListener('resize', measure)
})
</script>

<template>
  <section class="card test">
    <h1>Huis: testpagina</h1>

    <p
      v-if="data === null && problem === null"
      role="status"
    >
      Laden…
    </p>
    <p v-else-if="data?.connected === false">
      Home Assistant is nog niet gekoppeld.
      <a
        href="/instellingen/koppelingen/home-assistant"
        target="_blank"
        rel="noopener"
      >Koppeling instellen</a>
    </p>
    <template v-else-if="value !== null">
      <p class="name">
        {{ value.name }}
      </p>
      <p
        class="value"
        :class="{ old: !live }"
      >
        {{ shown }}<span
          v-if="available && value.unit !== null"
          class="unit"
        >&nbsp;{{ value.unit }}</span>
      </p>
      <p class="state">
        <span
          class="pill"
          :class="{ live }"
        >{{ live ? 'Live' : 'Niet live' }}</span>
        Gelezen om {{ clock.format(new Date(value.seen_at)) }}
      </p>
    </template>
    <p
      v-else-if="problem === null"
      role="status"
    >
      Wachten op de eerste waarde…
    </p>

    <p
      v-if="problem !== null"
      class="form-error"
      role="alert"
    >
      {{ problem }}
    </p>

    <dl class="facts">
      <div>
        <dt>Getoond in Home Assistant</dt>
        <dd>{{ framed ? 'ja' : 'nee' }}</dd>
      </div>
      <div>
        <dt>Beschikbaar scherm</dt>
        <dd>{{ size }}</dd>
      </div>
    </dl>
  </section>
</template>

<style scoped>
.test {
  display: flex;
  flex-direction: column;
  gap: 12px;
  justify-self: center;
  width: 100%;
  max-width: 460px;
}

p {
  margin: 0;
}

.name,
.facts {
  color: var(--color-text-muted);
}

.value {
  font-size: clamp(2.5rem, 12vw, 4rem);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
}

.value.old {
  color: var(--color-text-muted);
}

.unit {
  font-size: 0.45em;
  font-weight: 500;
}

.state {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.pill {
  padding: 2px 10px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  font-weight: 600;
}

.pill.live {
  border-color: transparent;
  background: var(--color-highlight);
}

.facts {
  display: grid;
  gap: 4px;
  margin: 0;
  padding-top: 12px;
  border-top: 1px solid var(--color-border);
  font-size: 0.875rem;
}

.facts div {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}

.facts dd {
  margin: 0;
}
</style>
