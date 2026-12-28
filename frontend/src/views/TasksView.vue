<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { listReports, reportCardRoute, reportSummarySchema, waitsFor, type ReportDetail, type ReportFilter, type ReportSummary } from '@/api/reports'
import ReportInbox from '@/components/reports/ReportInbox.vue'
import TaskChips from '@/components/tasks/TaskChips.vue'
import { fitsChip, taskChips, type ChipFacts, type TaskChip } from '@/components/tasks/task-board'

/**
 * Taken (design "Meldingen C" and the filter chips of "Taken", ADR 0029, 0057): every task of every project, the ones
 * you filed too, in one list with what waits for you on top and the conversation on the right. The chips are the same
 * as on a project's board. Owner and members; a member only sees the tasks of their own projects.
 */
const route = useRoute()
const router = useRouter()

const reports = ref<ReportSummary[] | null>(null)
const loadError = ref<string | null>(null)
const chip = ref<TaskChip>('all')
/** "Klaar" reads the closed tasks, every other chip the open ones. */
const filter = computed<ReportFilter>(() => (chip.value === 'done' ? 'closed' : 'open'))
const chipCounts = computed(() => {
  const counts: Partial<Record<TaskChip, number>> = {}
  if (chip.value !== 'done') for (const key of taskChips) if (key !== 'done') counts[key] = (reports.value ?? []).filter((report) => fitsChip(key, factsOf(report))).length
  return counts
})

function factsOf(report: ReportSummary): ChipFacts {
  return { done: report.status === 'klaar' || report.status === 'afgewezen', waitingOnYou: waitsFor(report), reported: report.reported }
}

const shown = computed(() => (reports.value ?? []).filter((report) => fitsChip(chip.value, factsOf(report))))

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
// Only "Klaar" reads another list from the server; the other chips filter the open tasks they already have.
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
  if (chip.value === 'done') chip.value = 'all'
  onChanged(report)
  // The report lives on as a card on its project's board (ADR 0033).
  await router.push(reportCardRoute(report))
}
</script>

<template>
  <div class="head">
    <h1>
      Taken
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

  <TaskChips
    v-model="chip"
    class="filters"
    :counts="chipCounts"
  />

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
        Taken laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="reports === null"
        class="hint"
      >
        Taken laden…
      </p>
      <p
        v-else-if="shown.length === 0"
        class="hint"
      >
        {{ chip === 'all' ? 'Geen open taken.' : 'Geen taken met dit filter.' }}
      </p>
      <ReportInbox
        v-else
        :reports="shown"
        :selected-id="selectedId"
      />
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :key="selectedId ?? String(route.name)"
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
  border-radius: var(--radius-pill);
  background: var(--tone-orange-bg);
  color: var(--tone-orange-text);
  font-size: 0.8125rem;
  font-weight: 600;
  vertical-align: middle;
}

.filters {
  margin: 16px 0;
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
