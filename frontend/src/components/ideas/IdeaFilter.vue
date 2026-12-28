<script setup lang="ts">
import { ideaStatuses, ideaStatusLabels } from '@/api/ideas'

import type { IdeaFilter } from './list'

/** Status chips above the list; one is always pressed. */
const model = defineModel<IdeaFilter>({ required: true })

const options: { value: IdeaFilter; label: string }[] = [
  { value: 'all', label: 'Alles' },
  ...ideaStatuses.map((status) => ({ value: status, label: ideaStatusLabels[status] })),
]
</script>

<template>
  <div
    class="filter"
    role="group"
    aria-label="Filter op status"
  >
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      class="chip"
      :aria-pressed="model === option.value"
      @click="model = option.value"
    >
      {{ option.label }}
    </button>
  </div>
</template>

<style scoped>
.filter {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.chip {
  min-height: var(--target-min);
  padding: 0 14px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  font-size: var(--text-md);
  cursor: pointer;
}

.chip[aria-pressed='true'] {
  border-color: var(--color-inverse-bg);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}
</style>
