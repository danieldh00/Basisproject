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
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
}

.pending {
  background: #e0f2fe;
  color: #075985;
}

.conflict {
  background: #fef3c7;
  color: #92400e;
}

.failed {
  background: #fee2e2;
  color: #991b1b;
}
</style>
