<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import { listActivity, type ActivitySummary } from '@/api/activity'
import { ApiError } from '@/api/errors'
import { fetchProject, listProjects, restoreProject, type Project } from '@/api/projects'
import { withAllTags } from '@/api/tags'
import { isMember } from '@/session'
import ArchivedProjects from '@/components/projects/ArchivedProjects.vue'
import { removeProject, upsertProject } from '@/components/projects/board'
import ProjectBoard from '@/components/projects/ProjectBoard.vue'
import TagFilter from '@/components/tags/TagFilter.vue'
import TasksBoard from '@/components/tasks/TasksBoard.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Projects board (P1, design C) with the create/edit panel as child route (design "Bewerken A").
 * The board keeps its list while the panel opens and closes; saves update it in place.
 * On `/projecten/:id/taken` the board area shows that project's task board instead (ADR 0031).
 */
const route = useRoute()
const router = useRouter()

const projects = ref<Project[] | null>(null)
/** GitHub activity per project id (ADR 0022); empty until loaded, and stays empty if that call fails. */
const activity = ref<ReadonlyMap<string, ActivitySummary>>(new Map())
const loadError = ref<string | null>(null)
const showArchive = ref(false)
const tagFilter = ref<string[]>([])
/** Last archived project, for the undo message. */
const lastArchived = ref<Project | null>(null)
const undo = useSubmit()
/** Bumped when the archive changes elsewhere (archive, undo), so an open archive list reloads. */
const archiveVersion = ref(0)

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null))
/** A report card opened on the board (ADR 0033): the board stays, the report takes the panel's place. */
const reportOpen = computed(() => route.name === 'project-report')
const panelOpen = computed(() => route.name === 'project' || route.name === 'project-new' || route.name === 'project-tasks' || reportOpen.value)
const visible = computed(() => withAllTags(projects.value ?? [], tagFilter.value))
const tasksOpen = computed(() => route.name === 'project-tasks' || reportOpen.value)
/** Bumped when the opened report changes, so the board reloads its cards (status, who has to act). */
const boardVersion = ref(0)
/** An archived project opened via a direct link is not on the board; fetched once for the task board. */
const fetchedProject = ref<Project | null>(null)
const tasksProject = computed<Project | null>(() => {
  if (!tasksOpen.value || selectedId.value === null) return null
  return projects.value?.find((p) => p.id === selectedId.value) ?? (fetchedProject.value?.id === selectedId.value ? fetchedProject.value : null)
})

watch(
  [tasksOpen, selectedId, () => projects.value === null],
  async () => {
    const id = selectedId.value
    if (!tasksOpen.value || id === null || projects.value === null || tasksProject.value !== null) return
    try {
      const fetched = await fetchProject(id)
      if (selectedId.value === id) fetchedProject.value = fetched
    } catch {
      // The panel beside it shows the load error.
    }
  },
  { immediate: true },
)

/** Tasks changed on the task board: reload the project so its progress and the card's count follow. */
async function onTasksChanged(): Promise<void> {
  const id = selectedId.value
  if (id === null) return
  try {
    const fresh = await fetchProject(id)
    if (fetchedProject.value?.id === id) fetchedProject.value = fresh
    if (fresh.archived_at === null) projects.value = upsertProject(projects.value ?? [], fresh)
  } catch {
    // The task change itself succeeded; the board catches up on the next change or reload.
  }
}

onMounted(async () => {
  // In parallel with the projects; the badges are extra, so a failure here never blocks the board.
  // GitHub activity is for the owner only (ADR 0026): a member would only get a 403.
  if (!isMember.value) {
    listActivity()
      // Keep what the panel already loaded: it can arrive first on a direct link and is never older.
      .then((map) => (activity.value = new Map([...map, ...activity.value])))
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
  if (fetchedProject.value?.id === project.id) fetchedProject.value = project
  // An archived project opened via a direct link can be edited, but it does not belong on the board.
  if (project.archived_at === null) projects.value = upsertProject(projects.value ?? [], project)
  // Like ideas: a new project that the tag filter would hide clears the filter, so it stays in view.
  if (route.name === 'project-new' && withAllTags([project], tagFilter.value).length === 0) tagFilter.value = []
  // Another or no repository: the card must not keep the badges of the previous one.
  const shown = activity.value.get(project.id)
  if (shown !== undefined && shown.github_repo !== project.github_repo) {
    const next = new Map(activity.value)
    next.delete(project.id)
    activity.value = next
  }
  if (route.name === 'project-new') await router.replace({ name: 'project', params: { id: project.id } })
}

async function onArchived(project: Project): Promise<void> {
  projects.value = removeProject(projects.value ?? [], project.id)
  lastArchived.value = project
  archiveVersion.value += 1
  await router.push({ name: 'projects' })
}

/** The panel loaded fresh activity for one project: keep its card in step. */
function onActivity(summary: ActivitySummary): void {
  activity.value = new Map(activity.value).set(summary.project_id, summary)
}

function onRestored(project: Project): void {
  projects.value = upsertProject(projects.value ?? [], project)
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
    :class="{ 'with-panel': panelOpen, 'with-tasks': tasksOpen }"
  >
    <div
      v-if="tasksOpen"
      class="board-area"
    >
      <TasksBoard
        v-if="tasksProject"
        :key="tasksProject.id"
        :project="tasksProject"
        :version="boardVersion"
        :readonly="isMember"
        @changed="onTasksChanged"
      />
      <p
        v-else
        class="hint"
      >
        Taken laden…
      </p>
    </div>
    <div
      v-else
      class="board-area"
    >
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
          Nog geen projecten. Begin met <RouterLink :to="{ name: 'project-new' }">
            een nieuw project
          </RouterLink>.
        </p>
        <div class="tag-row">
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
          Geen projecten met deze tags.
        </p>
        <ProjectBoard
          :projects="visible"
          :selected-id="selectedId"
          :activity="activity"
        />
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
        :key="reportOpen ? route.fullPath : undefined"
        :projects="reportOpen ? undefined : projects"
        class="panel-area"
        @changed="boardVersion++"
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

.board-area {
  display: flex;
  flex-direction: column;
  gap: 20px;
  min-width: 0;
}

/* Narrow screens: the panel comes first, so it is what the owner sees after tapping a card.
   On the task board the tasks are the point, so the panel follows them. */
.panel-area {
  order: -1;
}

.with-tasks .panel-area {
  order: 0;
}

/* main.css hides the board behind an open panel on a phone (ADR 0032); the task board is the point of its route,
   so it stays and the project panel follows below it. */
@media (width < 1024px) {
  .layout.with-tasks > .board-area {
    display: flex;
  }
}

@media (width >= 1024px) {
  .layout.with-panel {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 400px;
    align-items: start;
  }

  /* The task board needs the width; the panel beside it only holds the project details. */
  .layout.with-tasks {
    grid-template-columns: minmax(0, 1fr) 340px;
  }

  .panel-area {
    order: 0;
    position: sticky;
    top: 16px;
  }
}
.tag-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px 16px;
}

.manage-tags {
  display: inline-flex;
  align-items: center;
  min-height: 32px;
  margin-left: auto;
  font-size: 0.875rem;
}
</style>
