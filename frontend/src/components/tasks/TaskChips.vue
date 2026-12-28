<script setup lang="ts">
import { taskChips, taskChipLabels, type TaskChip } from './task-board'

/**
 * The filter chips of every task list (design "Taken", ADR 0057): Alles, Wacht op jou, Van melders, Klaar. Used on the
 * Taken screen and on a project's board, so both filter the same way. `counts` is optional.
 */
const props = defineProps<{ modelValue: TaskChip; counts?: Partial<Record<TaskChip, number>>; label?: string }>()
const emit = defineEmits<{ 'update:modelValue': [chip: TaskChip] }>()
</script>

<template>
  <div
    class="chips"
    role="group"
    :aria-label="props.label ?? 'Welke taken'"
  >
    <button
      v-for="chip in taskChips"
      :key="chip"
      type="button"
      class="chip"
      :aria-pressed="props.modelValue === chip"
      @click="emit('update:modelValue', chip)"
    >
      {{ taskChipLabels[chip] }}
      <span
        v-if="props.counts?.[chip] !== undefined"
        class="chip-count"
      >{{ props.counts[chip] }}</span>
    </button>
  </div>
</template>

<style scoped>
.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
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
  border-color: transparent;
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

.chip-count {
  font-size: var(--text-xs);
  font-weight: 600;
  opacity: 0.8;
}
</style>
