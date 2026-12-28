<script setup lang="ts">
import { computed } from 'vue'

import type { ExternalChange } from '@/api/externalSources'

/** Status of the open change on a record: queued, conflict or failed. Nothing when there is no open change. */
const props = defineProps<{ change: ExternalChange | null }>()

const labels = { pending: 'Wordt verstuurd', conflict: 'Conflict', failed: 'Mislukt', done: '' } as const
const label = computed(() => (props.change === null ? '' : labels[props.change.status]))
</script>

<template>
  <span
    v-if="label"
    class="badge"
    :class="change?.status"
  >{{ label }}</span>
</template>

<style scoped>
.badge {
  display: inline-block;
  padding: 2px 10px;
  border-radius: var(--radius-pill);
  font-size: var(--text-xs);
  font-weight: 600;
  white-space: nowrap;
}

.pending {
  background: var(--tone-blue-bg);
  color: var(--tone-blue-text);
}

.conflict {
  background: var(--tone-yellow-bg);
  color: var(--tone-yellow-text);
}

.failed {
  background: var(--tone-red-bg);
  color: var(--tone-red-text);
}
</style>
