<script setup lang="ts">
import { waitingLabel, type ReportStatus } from '@/api/reports'
import ReportStatusPill from '@/components/reports/ReportStatusPill.vue'

/**
 * The labels under a task title in the lists of the app: the same status pill and "Wacht op …" as on the desktop, plus a
 * line of details. On their own line, so a long label ("goedgekeurd · wacht op release") never squeezes the title.
 */
defineProps<{
  /** Null leaves the pill out, for a status that only repeats the column. */
  status: ReportStatus | null
  approved: boolean
  waiting: Parameters<typeof waitingLabel>[0]
  details: readonly string[]
}>()
</script>

<template>
  <span
    v-if="status !== null || waitingLabel(waiting) !== null || details.length > 0"
    class="labels"
  >
    <ReportStatusPill
      v-if="status !== null"
      :status="status"
      :approved="approved"
    />
    <span
      v-if="waitingLabel(waiting) !== null"
      class="pill waiting-on"
      :class="{ hot: waiting.waiting_on === 'you' }"
    >{{ waitingLabel(waiting) }}</span>
    <span
      v-if="details.length > 0"
      class="details"
    >{{ details.join(' · ') }}</span>
  </span>
</template>

<style scoped>
.labels {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  margin-top: 2px;
}

.waiting-on {
  font-size: var(--text-xs);
  font-weight: 600;
}

.details {
  min-width: 0;
  color: var(--color-text-muted);
  font-size: var(--text-sm);
  overflow-wrap: anywhere;
}
</style>
