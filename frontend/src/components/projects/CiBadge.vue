<script setup lang="ts">
import { ciStateLabels, type CiState } from '@/api/activity'

/** CI state as a small pill (ADR 0022). Shape and text carry the state, so it never depends on colour alone. */
defineProps<{ state: CiState }>()
</script>

<template>
  <span :class="['ci', state]">
    <svg
      aria-hidden="true"
      width="12"
      height="12"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      stroke-width="3"
      stroke-linecap="round"
    >
      <path
        v-if="state === 'success'"
        d="M5 12l5 5 9-10"
      />
      <path
        v-else-if="state === 'failure'"
        d="M6 6l12 12M18 6L6 18"
      />
      <circle
        v-else-if="state === 'pending'"
        cx="12"
        cy="12"
        r="7"
      />
      <path
        v-else
        d="M6 12h12"
      />
    </svg>{{ ciStateLabels[state] }}
  </span>
</template>

<style scoped>
.ci {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: var(--radius-pill);
  font-size: 0.75rem;
  font-weight: 500;
  white-space: nowrap;
}

.success {
  background: #dcfce7;
  color: #14532d;
}

.failure {
  background: #fee2e2;
  color: #7f1d1d;
}

.pending {
  background: #fef3c7;
  color: #78350f;
}

.none {
  background: var(--color-border);
  color: var(--color-text-muted);
}
</style>
