<script setup lang="ts">
import { statusLabel, type ReportStatus } from '@/api/reports'

const props = defineProps<{ status: ReportStatus; approved?: boolean }>()

/** CSS class per status label (labels contain spaces). */
const classes: Record<ReportStatus, string> = {
  akkoord: 'accepted',
  'vraag open': 'question',
  'in bouw': 'building',
  'PR open': 'pr-open',
  'te testen': 'testing',
  klaar: 'done',
  afgewezen: 'rejected',
}
</script>

<template>
  <span :class="['pill', props.approved && props.status === 'te testen' ? 'done' : classes[props.status]]">{{ statusLabel(props.status, props.approved === true) }}</span>
</template>

<style scoped>
/* Colour pairs pass 4.5:1; the label always says the status, so it never depends on colour alone. */
.pill {
  display: inline-block;
  padding: 2px 10px;
  border-radius: var(--radius-pill);
  font-size: var(--text-xs);
  font-weight: 600;
  white-space: nowrap;
}

.accepted { background: var(--tone-gray-bg); color: var(--tone-gray-text); }
.question { background: var(--tone-orange-bg); color: var(--tone-orange-text); }
.building { background: var(--tone-blue-bg); color: var(--tone-blue-text); }
.pr-open { background: var(--tone-purple-bg); color: var(--tone-purple-text); }
.testing { background: var(--tone-yellow-bg); color: var(--tone-yellow-text); }
.done { background: var(--tone-green-bg); color: var(--tone-green-text); }
.rejected { background: var(--tone-red-bg); color: var(--tone-red-text); }
</style>
