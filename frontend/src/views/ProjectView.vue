<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import { fetchActivity, type ActivitySummary } from '@/api/activity'
import { ApiError } from '@/api/errors'
import { fetchProject, listProjectSummaries, projectStatusLabels, type Project, type ProjectSummary } from '@/api/projects'
import { isMember } from '@/session'
import ActivityBadges from '@/components/projects/ActivityBadges.vue'
import { lastArchived } from '@/components/projects/archived'
import TasksBoard from '@/components/tasks/TasksBoard.vue'

/**
 * Project page (ADR 0036): one project with its task board on the full width. Editing the project (`bewerken`) and an
 * opened report card (`melding/:reportId`, ADR 0033) are child routes that open as a panel beside the board; on a narrow
 * screen the panel takes the whole screen (ADR 0032) and closing it brings the board back.
 */
const props = defineProps<{ id: string }>()
const route = useRoute()
const router = useRouter()

const project = ref<Project | null>(null)
const summary = ref<ProjectSummary | null>(null)
const activity = ref<ActivitySummary | null>(null)
const loadError = ref<string | null>(null)
/** Bumped when the opened report changes, so the board reloads its cards (status, who has to act). */
const boardVersion = ref(0)

const panelOpen = computed(() => route.name === 'project-edit' || route.name === 'project-report')
const reportOpen = computed(() => route.name === 'project-report')
const openCount = computed(() => (project.value ? project.value.tasks_total - project.value.tasks_done : 0))

// Only the newest request may set the figures: quick task changes can answer out of order.
let summaryRequest = 0

async function loadSummary(id: string): Promise<void> {
  const request = ++summaryRequest
  try {
    const map = await listProjectSummaries()
    if (props.id === id && request === summaryRequest) summary.value = map.get(id) ?? null
  } catch {
    // The figures are extra; the board itself still works.
  }
}

async function load(): Promise<void> {
  const id = props.id
  project.value = null
  summary.value = null
  activity.value = null
  loadError.value = null
  void loadSummary(id)
  try {
    const fetched = await fetchProject(id)
    if (props.id !== id) return
    project.value = fetched
    // GitHub activity (live version, CI) is for the owner only (ADR 0026).
    if (fetched.github_repo !== null && !isMember.value) {
      fetchActivity(id)
        .then((found) => {
          if (props.id === id) activity.value = found
        })
        .catch(() => undefined)
    }
  } catch (e) {
    if (props.id === id) loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

watch(() => props.id, load, { immediate: true })

/** A change in the report panel (answer, status): reload the board and the figures in the head. */
function onPanelChanged(): void {
  boardVersion.value++
  void loadSummary(props.id)
}

/** Tasks changed on the board: reload the project and its figures so the header follows. */
async function onTasksChanged(): Promise<void> {
  const id = props.id
  void loadSummary(id)
  try {
    const fresh = await fetchProject(id)
    if (props.id === id) project.value = fresh
  } catch {
    // The task change itself succeeded; the header catches up on the next change or reload.
  }
}

function onSaved(saved: Project): void {
  if (saved.id === props.id) project.value = saved
  // Repository removed or changed: the badges of the old one no longer apply.
  if (activity.value !== null && activity.value.github_repo !== saved.github_repo) activity.value = null
}

async function onArchived(archived: Project): Promise<void> {
  lastArchived.value = archived
  await router.push({ name: 'projects' })
}

function onActivity(found: ActivitySummary): void {
  if (found.project_id === props.id) activity.value = found
}
</script>

<template>
  <div class="head">
    <div class="title">
      <RouterLink
        :to="{ name: 'projects' }"
        class="back"
      >
        ← Projecten
      </RouterLink>
      <span
        v-if="project"
        class="meta"
      >
        <span class="code">{{ project.code }}</span>
        <span class="pill">{{ projectStatusLabels[project.status] }}</span>
        <ActivityBadges
          v-if="activity"
          :activity="activity"
        />
      </span>
      <h1>{{ project?.name ?? 'Project' }}</h1>
      <span
        v-if="project"
        class="counts"
      >
        <template v-if="summary">
          <span><b>{{ summary.todo }}</b> te doen</span>
          <span><b>{{ summary.doing }}</b> bezig</span>
          <span><b>{{ summary.waiting }}</b> wacht</span>
          <span v-if="summary.reports_open > 0"><b>{{ summary.reports_open }}</b> {{ summary.reports_open === 1 ? 'melding' : 'meldingen' }}</span>
          <span
            v-if="summary.waiting_on_you > 0"
            class="you"
          >{{ summary.waiting_on_you }} wacht op jou</span>
        </template>
        <span v-else><b>{{ openCount }}</b> open</span>
      </span>
    </div>
    <div
      v-if="project"
      class="head-actions"
    >
      <RouterLink
        :to="{ name: 'project-edit', params: { id: project.id } }"
        class="btn btn-secondary edit"
      >
        {{ isMember ? 'Details' : 'Bewerken' }}
      </RouterLink>
    </div>
  </div>

  <p
    v-if="project?.archived_at"
    class="hint"
  >
    Dit project is gearchiveerd. Zet het terug via het archief.
  </p>

  <div
    class="layout"
    :class="{ 'with-panel': panelOpen }"
  >
    <div class="board-area">
      <p
        v-if="loadError"
        class="form-error"
        role="alert"
      >
        Project laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="project === null"
        class="hint"
      >
        Taken laden…
      </p>
      <TasksBoard
        v-else
        :key="project.id"
        :project="project"
        :version="boardVersion"
        :readonly="isMember"
        @changed="onTasksChanged"
      />
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :key="reportOpen ? String(route.params.reportId) : undefined"
        :projects="reportOpen ? undefined : (project ? [project] : null)"
        class="panel-area"
        @changed="onPanelChanged"
        @saved="onSaved"
        @archived="onArchived"
        @activity="onActivity"
      />
    </RouterView>
  </div>
</template>

<style scoped>
.head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px 24px;
}

.title {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

h1 {
  overflow-wrap: anywhere;
}

.back {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  min-height: 1.5rem;
  font-size: var(--text-md);
}

.meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  font-size: var(--text-xs);
  color: var(--color-text-muted);
}

.code {
  font-weight: 600;
}

.pill {
  padding: 0 8px;
  border-radius: var(--radius-pill);
  background: var(--color-column);
  white-space: nowrap;
}

.counts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 14px;
  font-size: var(--text-sm);
  color: var(--color-text-muted);
}

.counts > span {
  white-space: nowrap;
}

.counts b {
  color: var(--color-text);
  font-size: var(--text-md);
  font-variant-numeric: tabular-nums;
}

.you {
  padding: 0 9px;
  border-radius: var(--radius-pill);
  background: var(--color-highlight);
  color: var(--color-text);
  font-size: var(--text-xs);
  font-weight: 600;
}

.head-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.edit {
  display: inline-flex;
  align-items: center;
  text-decoration: none;
}

.layout {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.board-area {
  display: flex;
  flex-direction: column;
  gap: 20px;
  min-width: 0;
}

/* Phone: the button beside the name, so the board starts higher on the screen. */
@media (width < 720px) {
  .head {
    flex-wrap: nowrap;
    align-items: flex-start;
    gap: 12px;
  }

  .edit {
    padding: 0 14px;
    font-size: var(--text-md);
  }
}

@media (width >= 1024px) {
  .layout.with-panel {
    display: grid;
    grid-template-columns: minmax(0, 1fr) clamp(400px, 42vw, 680px);
    align-items: start;
  }

  .panel-area {
    position: sticky;
    top: 16px;
    max-height: calc(100vh - 32px);
    overflow-y: auto;
  }
}
</style>
