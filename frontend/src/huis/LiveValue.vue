<script setup lang="ts">
import { computed } from 'vue'

import { fetchHouseLive, houseErrorLabel } from '@/api/house'

import { useHouseLive } from './useHouseLive'

/** The one live value of the koppeling, small. Only shown while there is no device file yet. */
const { data, error } = useHouseLive(() => fetchHouseLive())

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
</script>

<template>
  <div
    v-if="value !== null || problem !== null"
    class="live"
  >
    <template v-if="value !== null">
      <span class="name">{{ value.name }}</span>
      <span
        class="value"
        :class="{ old: !live }"
      >{{ shown }}<template v-if="available && value.unit !== null">&nbsp;{{ value.unit }}</template></span>
      <span
        class="pill"
        :class="{ on: live }"
      >{{ live ? 'Live' : `Niet live, gelezen om ${clock.format(new Date(value.seen_at))}` }}</span>
    </template>
    <span
      v-if="problem !== null"
      class="problem"
      role="alert"
    >{{ problem }}</span>
  </div>
</template>

<style scoped>
.live {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  max-width: 260px;
  text-align: right;
}

.name,
.pill {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.value {
  font-size: 1.5rem;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  line-height: 1.25;
}

.value.old {
  color: var(--color-text-muted);
}

.pill::before {
  content: '';
  display: inline-block;
  width: 8px;
  height: 8px;
  margin-right: 6px;
  border: 1.5px solid currentcolor;
  border-radius: 50%;
}

.pill.on::before {
  border-color: transparent;
  background: #2f7d4f;
}

.problem {
  color: var(--color-danger);
  font-size: 0.8125rem;
}
</style>
