<script setup lang="ts">
import { computed } from 'vue'

import { wineTraits, type Wine, type WineTrait } from '@/api/wines'

import { traitHints, traitLabels } from './text'

/** The taste profile of a wine as six bars with a plain-words line; unknown traits are left out (ADR 0066). */
const props = defineProps<{ wine: Wine }>()

const rows = computed(() =>
  wineTraits
    .map((trait: WineTrait) => ({ trait, value: props.wine[trait], estimated: props.wine.estimated.includes(trait) }))
    .flatMap((row) => (row.value === null ? [] : [{ ...row, value: row.value }])),
)

function hint(trait: WineTrait, value: number): string {
  if (value <= 2) return traitHints[trait][0]
  if (value >= 4) return traitHints[trait][1]
  return 'middel'
}
</script>

<template>
  <ul
    v-if="rows.length > 0"
    class="bars"
  >
    <li
      v-for="row in rows"
      :key="row.trait"
    >
      <div class="head">
        <span>{{ traitLabels[row.trait] }}<small v-if="row.estimated"> · geschat</small></span>
        <small>{{ hint(row.trait, row.value) }}</small>
      </div>
      <div
        class="bar"
        role="img"
        :aria-label="`${traitLabels[row.trait]}: ${row.value} van 5`"
      >
        <span :style="{ width: `${row.value * 20}%` }" />
      </div>
    </li>
  </ul>
  <p
    v-else
    class="hint"
  >
    Nog geen smaakprofiel. Vraag Claude om deze wijn op te zoeken.
  </p>
</template>

<style scoped>
.bars {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.head {
  display: flex;
  justify-content: space-between;
  gap: 8px;
  font-weight: 500;
}

.head small {
  color: var(--color-text-muted);
  font-weight: 400;
  text-align: right;
}

.bar {
  height: 8px;
  margin-top: 4px;
  border-radius: 4px;
  background: var(--color-column);
  overflow: hidden;
}

.bar span {
  display: block;
  height: 100%;
  background: var(--color-accent);
}
</style>
