<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { reportCardRoute, waitingLabel, waitsFor, type ReportStatus, type ReportSummary } from '@/api/reports'
import { formatDateTime } from '@/format'

import ReportStatusPill from './ReportStatusPill.vue'

/**
 * The Taken screen (ADR 0033, 0057, 0107): what waits for you first (an open question on your own report, something to
 * test), then the rest per status. The groups are columns as far as the width allows, so beside an opened conversation and
 * on a phone they stand below each other. Within a group the order the API sends (most recently changed first). Every row
 * says for whom an open question waits and opens the task's card on its project's board, where the conversation lives.
 */
const props = defineProps<{ reports: readonly ReportSummary[]; selectedId: string | null }>()

type GroupKey = 'waiting' | 'todo' | 'doing' | 'others' | 'done' | 'rejected'

const titles: readonly { key: GroupKey; title: string }[] = [
  { key: 'waiting', title: 'Wacht op jou' },
  { key: 'todo', title: 'Te doen' },
  { key: 'doing', title: 'Bezig' },
  { key: 'others', title: 'Wacht op anderen' },
  { key: 'done', title: 'Klaar' },
  { key: 'rejected', title: 'Afgewezen' },
]

const groupOf: Record<ReportStatus, GroupKey> = {
  akkoord: 'todo',
  'in bouw': 'doing',
  'PR open': 'doing',
  'vraag open': 'others',
  'te testen': 'others',
  klaar: 'done',
  afgewezen: 'rejected',
}

const groups = computed(() =>
  titles
    .map((group) => ({ ...group, items: props.reports.filter((report) => (waitsFor(report) ? 'waiting' : groupOf[report.status]) === group.key) }))
    .filter((group) => group.items.length > 0),
)
</script>

<template>
  <div class="inbox">
    <section
      v-for="group in groups"
      :key="group.key"
      :aria-labelledby="`inbox-${group.key}`"
      :class="['group', group.key]"
    >
      <h2 :id="`inbox-${group.key}`">
        {{ group.title }} <span class="count">({{ group.items.length }})</span>
      </h2>
      <ul>
        <li
          v-for="report in group.items"
          :key="report.id"
        >
          <RouterLink
            :to="reportCardRoute(report)"
            class="row"
            :class="{ selected: report.id === props.selectedId, lit: waitsFor(report) }"
            :aria-current="report.id === props.selectedId ? 'true' : undefined"
          >
            <span class="top">
              <span class="code">{{ report.code }}</span>
              <ReportStatusPill
                :status="report.status"
                :approved="report.approval?.state === 'approved'"
              />
            </span>
            <span class="title">{{ report.title }}</span>
            <span
              v-if="waitingLabel(report)"
              class="waiting-on"
              :class="{ you: report.waiting_on === 'you' }"
            >{{ waitingLabel(report) }}</span>
            <span class="meta">
              <template v-if="report.type !== null">{{ report.type }}<template v-if="report.priority !== null"> · {{ report.priority }}</template> · </template>{{ report.project ?? '' }}<template v-if="report.project"> · </template>{{ report.comments }} {{ report.comments === 1 ? 'reactie' : 'reacties' }} · {{ formatDateTime(report.updated_at) }}
            </span>
          </RouterLink>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.inbox {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  align-items: start;
  gap: 16px;
}

.group {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
  padding: 18px 14px 14px;
  border-radius: var(--radius-lg);
  background: var(--color-surface);
}

h2 {
  margin: 0 6px;
  font-size: var(--text-lg);
  font-weight: 600;
}

.count {
  color: var(--color-text-muted);
  font-weight: 400;
}

ul {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.row {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-height: var(--target-min);
  padding: 14px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-raised);
  color: var(--color-text);
  text-decoration: none;
}

.row.lit {
  background: var(--color-lit);
}

.row:hover {
  box-shadow: var(--shadow-hover);
}

.row.selected {
  outline: 2px solid var(--color-inverse-bg);
  outline-offset: 2px;
}

.top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.code {
  font-size: var(--text-xs);
  font-weight: 600;
  color: var(--color-text-muted);
}

.title {
  font-weight: 600;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.waiting-on {
  align-self: flex-start;
  color: var(--color-accent);
  font-size: var(--text-sm);
  font-weight: 600;
}

.meta {
  font-size: var(--text-sm);
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}
</style>
