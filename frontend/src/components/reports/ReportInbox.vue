<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { reportCardRoute, waitingLabel, waitsFor, type ReportSummary } from '@/api/reports'
import { formatDateTime } from '@/format'

import ReportStatusPill from './ReportStatusPill.vue'

/**
 * List of the Taken screen (design "Meldingen C", ADR 0033, 0057): what waits for you on top (an open question on your
 * own report), the rest below, most recently changed first (the order the API sends). Every row says for whom an open
 * question waits and opens the task's card on its project's board, where the conversation lives.
 */
const props = defineProps<{ reports: readonly ReportSummary[]; selectedId: string | null }>()

const waiting = computed(() => props.reports.filter((report) => waitsFor(report)))
const others = computed(() => props.reports.filter((report) => !waitsFor(report)))
const groups = computed(() =>
  [
    { key: 'waiting', title: 'Wacht op jou', items: waiting.value },
    { key: 'others', title: waiting.value.length > 0 ? 'Overige taken' : 'Taken', items: others.value },
  ].filter((group) => group.items.length > 0),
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
            :class="{ selected: report.id === props.selectedId }"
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
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.group {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

h2 {
  margin: 0;
  font-size: 0.875rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--color-text-muted);
}

.waiting h2 {
  color: #9a3412;
}

.count {
  font-weight: 500;
}

ul {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.row {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-height: var(--target-min);
  padding: 12px 14px;
  border-radius: 10px;
  background: var(--color-surface);
  box-shadow: 0 1px 2px rgb(41 37 36 / 8%);
  color: var(--color-text);
  text-decoration: none;
}

.waiting .row {
  box-shadow: inset 0 0 0 1px #fdba74;
}

.row:hover {
  box-shadow: 0 2px 6px rgb(41 37 36 / 16%);
}

.row.selected {
  outline: 2px solid var(--color-accent);
}

.top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.code {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--color-text-muted);
}

.title {
  font-weight: 500;
  overflow-wrap: anywhere;
}

.waiting-on {
  align-self: flex-start;
  padding: 1px 8px;
  border-radius: 999px;
  background: #f5f5f4;
  color: #44403c;
  font-size: 0.75rem;
  font-weight: 600;
}

.waiting-on.you {
  background: #ffedd5;
  color: #9a3412;
}

.meta {
  font-size: 0.8125rem;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}
</style>
