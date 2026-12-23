<script setup lang="ts">
import { ref } from 'vue'
import { RouterLink } from 'vue-router'

import { listReports, type ReportFilter, type ReportSummary } from '@/api/reports'
import { formatDateTime } from '@/format'

import TaskLabels from '../components/TaskLabels.vue'
import { clientFor } from '../client'
import { useLive } from '../live'

/** Meldingen (ADR 0053): the inbox, open ones first; a report with an open question for you is marked. */
const client = clientFor('reports')
const filter = ref<ReportFilter>('open')
const reports = useLive(() => listReports(filter.value, client))

/** Type and priority (when a reporter filed it) and the number of replies, as in the desktop inbox. */
function details(report: ReportSummary): string[] {
  const kind = report.type === null ? [] : [report.type, ...(report.priority === null ? [] : [report.priority])]
  return report.comments === 0 ? kind : [...kind, `${String(report.comments)} ${report.comments === 1 ? 'reactie' : 'reacties'}`]
}

function show(next: ReportFilter): void {
  filter.value = next
  void reports.reload()
}
</script>

<template>
  <main class="page">
    <div
      class="segmented"
      role="group"
      aria-label="Filter"
    >
      <button
        type="button"
        :aria-pressed="filter === 'open'"
        @click="show('open')"
      >
        Open
      </button>
      <button
        type="button"
        :aria-pressed="filter === 'closed'"
        @click="show('closed')"
      >
        Gesloten
      </button>
    </div>
    <p
      v-if="reports.error.value && reports.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ reports.error.value }}
    </p>
    <p
      v-else-if="reports.loading.value"
      class="hint"
    >
      Laden…
    </p>
    <ul class="list">
      <li
        v-for="report in reports.data.value ?? []"
        :key="report.id"
      >
        <RouterLink
          :to="{ name: 'report', params: { id: report.id } }"
          class="row"
        >
          <span class="grow">
            <span class="title">{{ report.title }}</span>
            <span class="meta">{{ report.code }} · {{ report.project ?? 'Project' }} · {{ formatDateTime(report.updated_at) }}</span>
            <TaskLabels
              :status="report.status"
              :approved="report.approval?.state === 'approved'"
              :waiting="report"
              :details="details(report)"
            />
          </span>
        </RouterLink>
      </li>
    </ul>
    <p
      v-if="reports.data.value?.length === 0"
      class="hint"
    >
      Geen taken.
    </p>
  </main>
</template>
