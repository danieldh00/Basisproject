<script setup lang="ts">
import type { ReportStatus } from '@/api/reports'

const props = defineProps<{ status: ReportStatus }>()

/** CSS class per status label (labels contain spaces). */
const classes: Record<ReportStatus, string> = {
  akkoord: 'accepted',
  'vraag open': 'question',
  'in bouw': 'building',
  'PR open': 'pr-open',
  klaar: 'done',
  afgewezen: 'rejected',
}
</script>

<template>
  <span :class="['pill', classes[props.status]]">{{ props.status }}</span>
</template>

<style scoped>
/* Colour pairs pass 4.5:1; the label always says the status, so it never depends on colour alone. */
.pill {
  display: inline-block;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
}

.accepted { background: #f5f5f4; color: #44403c; }
.question { background: #ffedd5; color: #9a3412; }
.building { background: #e0f2fe; color: #075985; }
.pr-open { background: #ede9fe; color: #5b21b6; }
.done { background: #dcfce7; color: #166534; }
.rejected { background: #fee2e2; color: #991b1b; }
</style>
