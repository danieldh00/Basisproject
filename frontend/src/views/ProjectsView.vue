<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import { listActivity, type ActivitySummary } from '@/api/activity'
import { ApiError } from '@/api/errors'
import {
  listProjects,
  listProjectSummaries,
  projectStatuses,
  projectStatusLabels,
  restoreProject,
  type Project,
  type ProjectStatus,
  type ProjectSummary,
} from '@/api/projects'
import { withAllTags } from '@/api/tags'
import { isMember } from '@/session'
import ArchivedProjects from '@/components/projects/ArchivedProjects.vue'
import { lastArchived } from '@/components/projects/archived'
import { upsertProject } from '@/components/projects/board'
import ProjectRow from '@/components/projects/ProjectRow.vue'
import TagFilter from '@/components/tags/TagFilter.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Projects overview (ADR 0036, design A "lijst met rijen"): every project as one row with its task figures and most
 * important open tasks. A row opens the project page with its task board. Creating a project opens the panel beside the
 * list (child route `/projecten/nieuw`). Filters: status (done hidden by default) and tags.
 */
const route = useRoute()
const router = useRouter()

const projects = ref<Project[] | null>(null)
/** Task figures per project id; empty until loaded, and stays empty if that call fails (rows show less). */
const summaries = ref<ReadonlyMap<string, ProjectSummary>>(new Map())
/** GitHub activity per project id (ADR 0022), owner only. */
const activity = ref<ReadonlyMap<string, ActivitySummary>>(new Map())
const loadError = ref<string | null>(null)
const showArchive = ref(false)
const tagFilter = ref<string[]>([])
/** Statuses shown; "Afgerond" is hidden until chosen, so the list starts with the work that is still going. */
const statusFilter = ref<ProjectStatus[]>(['active', 'planned', 'on_hold'])
const undo = useSubmit()
/** Bumped when the archive changes elsewhere (undo, restore), so an open archive list reloads. */
const archiveVersion = ref(0)

const panelOpen = computed(() => route.name === 'project-new')
const withStatus = computed(() => (projects.value ?? []).filter((project) => statusFilter.value.includes(project.status)))
const visible = computed(() => withAllTags(withStatus.value, tagFilter.value))
const statusCounts = computed(() => {
  const counts = new Map<ProjectStatus, number>()
  for (const project of projects.value ?? []) counts.set(project.status, (counts.get(project.status) ?? 0) + 1)
  return counts
})

function toggleStatus(status: ProjectStatus): void {
  statusFilter.value = statusFilter.value.includes(status)
    ? statusFilter.value.filter((shown) => shown !== status)
    : projectStatuses.filter((shown) => shown === status || statusFilter.value.includes(shown))
}

function loadSummaries(): void {
  listProjectSummaries()
    .then((map) => (summaries.value = map))
    .catch(() => undefined)
}

onMounted(async () => {
  // In parallel with the projects; figures and badges are extra, so a failure there never blocks the list.
  loadSummaries()
  if (!isMember.value) {
    listActivity()
      .then((map) => (activity.value = map))
      .catch(() => undefined)
  }
  try {
    projects.value = await listProjects()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

async function onSaved(project: Project): Promise<void> {
  lastArchived.value = null
  projects.value = upsertProject(projects.value ?? [], project)
  // A new project that a filter would hide clears that filter, so it stays in view.
  if (withAllTags([project], tagFilter.value).length === 0) tagFilter.value = []
  if (!statusFilter.value.includes(project.status)) toggleStatus(project.status)
  await router.push({ name: 'project', params: { id: project.id } })
}

function onRestored(project: Project): void {
  projects.value = upsertProject(projects.value ?? [], project)
  loadSummaries()
}

async function onUndo(): Promise<void> {
  const project = lastArchived.value
  if (project === null) return
  const restored = await undo.attempt(() => restoreProject(project.id))
  if (restored !== null) {
    onRestored(restored)
    lastArchived.value = null
    archiveVersion.value += 1
  }
}
</script>

<template>
  <div class="head">
    <h1>Mijn projecten</h1>
    <div
      v-if="!isMember"
      class="head-actions"
    >
      <button
        type="button"
        class="btn btn-secondary"
        :aria-pressed="showArchive"
        @click="showArchive = !showArchive"
      >
        {{ showArchive ? 'Archief verbergen' : 'Archief tonen' }}
      </button>
      <RouterLink
        :to="{ name: 'project-new' }"
        class="btn btn-primary new"
      >
        Nieuw project
      </RouterLink>
    </div>
  </div>

  <div
    class="notice"
    role="status"
  >
    <template v-if="lastArchived">
      <span>{{ lastArchived.code }} is gearchiveerd.</span>
      <button
        type="button"
        class="btn-link"
        :disabled="undo.busy.value"
        @click="onUndo"
      >
        Ongedaan maken
      </button>
      <span
        v-if="undo.error.value"
        class="form-error"
      >Terugzetten mislukt: {{ undo.error.value }}</span>
    </template>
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
        Projecten laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="projects === null"
        class="hint"
      >
        Projecten laden…
      </p>
      <template v-else>
        <p
          v-if="projects.length === 0 && !panelOpen"
          class="hint"
        >
          Nog geen projecten.<template v-if="!isMember">
            Begin met <RouterLink :to="{ name: 'project-new' }">
              een nieuw project
            </RouterLink>.
          </template>
        </p>
        <div class="filter-row">
          <div
            class="status-filter"
            role="group"
            aria-label="Status tonen"
          >
            <button
              v-for="status in projectStatuses"
              :key="status"
              type="button"
              class="chip"
              :aria-pressed="statusFilter.includes(status)"
              @click="toggleStatus(status)"
            >
              {{ projectStatusLabels[status] }} <span class="chip-count">{{ statusCounts.get(status) ?? 0 }}</span>
            </button>
          </div>
          <TagFilter
            v-model="tagFilter"
            :items="projects"
          />
          <RouterLink
            v-if="!isMember"
            :to="{ name: 'tags' }"
            class="manage-tags"
          >
            Tags beheren
          </RouterLink>
        </div>
        <p
          v-if="projects.length > 0 && visible.length === 0"
          class="hint"
        >
          Geen projecten met deze status of tags.
        </p>
        <ul
          v-else
          class="rows"
          aria-label="Projecten"
        >
          <li
            v-for="project in visible"
            :key="project.id"
          >
            <ProjectRow
              :project="project"
              :summary="summaries.get(project.id) ?? null"
              :activity="activity.get(project.id) ?? null"
            />
          </li>
        </ul>
      </template>
      <ArchivedProjects
        v-if="showArchive"
        :key="archiveVersion"
        @restored="onRestored"
      />
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :projects="projects"
        class="panel-area"
        @saved="onSaved"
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

.head-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.new {
  display: inline-flex;
  align-items: center;
  text-decoration: none;
}

.notice {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  /* Always rendered (also when empty) so screen readers know the live region before a message arrives. */
}

.layout {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.list-area {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}

.panel-area {
  order: -1;
}

@media (width >= 1024px) {
  .layout.with-panel {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 400px;
    align-items: start;
  }

  .panel-area {
    order: 0;
    position: sticky;
    top: 16px;
  }
}

.filter-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}

.status-filter {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
  min-height: 32px;
  padding: 0 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  font-size: 0.875rem;
  cursor: pointer;
}

.chip[aria-pressed='true'] {
  border-color: var(--color-inverse-bg);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

.chip-count {
  font-variant-numeric: tabular-nums;
  opacity: 0.8;
}

.manage-tags {
  display: inline-flex;
  align-items: center;
  min-height: 32px;
  margin-left: auto;
  font-size: 0.875rem;
}

.rows {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
