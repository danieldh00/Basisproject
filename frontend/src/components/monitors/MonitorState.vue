<script setup lang="ts">
import { stateLabels, type MonitorState } from '@/api/monitors'

/**
 * The state of a monitor as a dot and a word (ADR 0071): the word carries the meaning, the colour only helps, so it
 * also works without telling green from red.
 */
defineProps<{ state: MonitorState }>()
</script>

<template>
  <span
    class="state"
    :class="state"
  >
    <span
      class="dot"
      aria-hidden="true"
    />
    {{ stateLabels[state] }}
  </span>
</template>

<style scoped>
.state {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--text-md);
  font-weight: 600;
  white-space: nowrap;
}

.dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: currentcolor;
}

.up {
  color: var(--tone-green-text);
}

.degraded {
  color: var(--tone-yellow-text);
}

.down {
  color: var(--color-danger);
}

.unknown {
  color: var(--color-text-muted);
}
</style>
