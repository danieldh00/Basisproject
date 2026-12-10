<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { listReports, reportCardRoute, reportSummarySchema, waitsFor, type ReportDetail, type ReportFilter, type ReportSummary } from '@/api/reports'
import ReportInbox from '@/components/reports/ReportInbox.vue'

/**
 * Meldingen (design "Meldingen C", ADR 0029): an inbox with what waits for you on top, the conversation on the right.
 * Owner and members; a member only sees the reports of their own projects.
 */
const route = useRoute()
const router = useRouter()

const reports = ref<ReportSummary[] | null>(null)
const loadError = ref<string | null>(null)
const filter = ref<ReportFilter>('open')
const filters: readonly { value: ReportFilter; label: string }[] = [
  { value: 'open', label: 'Open' },
  { value: 'closed', label: 'Afgesloten' },
  { value: 'all', label: 'Alles' },
]

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null))
const panelOpen = computed(() => route.name === 'report' || route.name === 'report-new')
const waitingCount = computed(() => (reports.value ?? []).filter((report) => waitsFor(report)).length)

async function load(): Promise<void> {
  loadError.value = null
  const wanted = filter.value
  try {
    const fetched = await listReports(wanted)
    if (filter.value === wanted) reports.value = fetched
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(load)
watch(filter, load)

/** Keeps the inbox row in step with what the conversation shows, without reloading the whole list. */
function onChanged(report: ReportDetail): void {
  const list = reports.value
  if (list === null) return
  const index = list.findIndex((item) => item.id === report.id)
  const comments = report.comments.filter((comment) => comment.kind === 'comment').length
  const updated: ReportSummary = reportSummarySchema.parse({ ...report, comments })
  const rest = index === -1 ? list : [...list.slice(0, index), ...list.slice(index + 1)]
  reports.value = fitsFilter(updated.status, filter.value) ? [updated, ...rest] : rest
}

/** Whether a report with this status belongs in the list under the active filter. */
function fitsFilter(status: ReportSummary['status'], active: ReportFilter): boolean {
  if (active === 'all') return true
  const closed = status === 'klaar' || status === 'afgewezen'
  return active === 'closed' ? closed : !closed
}

async function onCreated(report: ReportDetail): Promise<void> {
  if (filter.value === 'closed') filter.value = 'open'
  onChanged(report)
  // The report lives on as a card on its project's board (ADR 0033).
  await router.push(reportCardRoute(report))
}
</script>

<template>
  <div class="head">
    <h1>
      Meldingen
      <span
        v-if="waitingCount > 0"
        class="badge"
      >{{ waitingCount }} wacht op jou</span>
    </h1>
    <RouterLink
      :to="{ name: 'report-new' }"
      class="btn btn-primary"
    >
      Nieuwe melding
    </RouterLink>
  </div>

  <div
    class="filters"
    role="group"
    aria-label="Welke meldingen"
  >
    <button
      v-for="item in filters"
      :key="item.value"
      type="button"
      class="btn btn-secondary"
      :aria-pressed="filter === item.value"
      @click="filter = item.value"
    >
      {{ item.label }}
    </button>
  </div>

  <div
    class="layout"
    :class="{ 'with-panel': panelOpen }"
  >
    <div class="list-area">
      <p
        v-if="loadError"
        class="form-error"
        role="alert"
      >
        Meldingen laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="reports === null"
        class="hint"
      >
        Meldingen laden…
      </p>
      <p
        v-else-if="reports.length === 0"
        class="hint"
      >
        {{ filter === 'open' ? 'Geen open meldingen.' : 'Geen meldingen met dit filter.' }}
      </p>
      <ReportInbox
        v-else
        :reports="reports"
        :selected-id="selectedId"
      />
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :key="route.fullPath"
        class="panel-area"
        @changed="onChanged"
        @created="onCreated"
      />
    </RouterView>
  </div>
</template>

<style scoped>
.head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 24px;
}

.badge {
  display: inline-block;
  margin-left: 8px;
  padding: 2px 10px;
  border-radius: 999px;
  background: #ffedd5;
  color: #9a3412;
  font-size: 0.8125rem;
  font-weight: 600;
  vertical-align: middle;
}

.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 16px 0;
}

.filters .btn[aria-pressed='true'] {
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

.layout {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.list-area {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
}

/* Narrow screens: the conversation comes first, so it is what you see after tapping a report. */
.panel-area {
  order: -1;
}

@media (width >= 1024px) {
  .layout.with-panel {
    display: grid;
    grid-template-columns: minmax(300px, 380px) minmax(0, 1fr);
    align-items: start;
  }

  .panel-area {
    order: 0;
  }
}
</style>
