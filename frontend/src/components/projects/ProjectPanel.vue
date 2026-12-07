<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import type { ActivitySummary } from '@/api/activity'
import { ApiError } from '@/api/errors'
import { archiveProject, fetchProject, projectStatusLabels, type Project } from '@/api/projects'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'
import { isMember } from '@/session'

import ProjectActivity from './ProjectActivity.vue'
import ProjectForm from './ProjectForm.vue'

/**
 * Side panel next to the board (design "Bewerken A"): create a project (no id) or edit one.
 * Routed (`/projecten/nieuw`, `/projecten/:id`), so a project can be linked and the back button closes it.
 */
/** `projects` is the board's list, or null while it is still loading. */
const props = defineProps<{ id?: string; projects: readonly Project[] | null }>()
const emit = defineEmits<{ saved: [project: Project]; archived: [project: Project]; activity: [activity: ActivitySummary] }>()

const loaded = ref<Project | null>(null)
const loadError = ref<string | null>(null)
const heading = ref<HTMLElement | null>(null)
const archiving = useSubmit()

/** The board already holds active projects; only a direct link to an archived (or unknown) one needs a fetch. */
const project = computed<Project | null>(() => {
  if (props.id === undefined) return null
  return props.projects?.find((p) => p.id === props.id) ?? (loaded.value?.id === props.id ? loaded.value : null)
})

async function load(): Promise<void> {
  loadError.value = null
  if (props.id === undefined || props.projects === null || project.value !== null) return
  const id = props.id
  try {
    const fetched = await fetchProject(id)
    // The owner may have opened another project meanwhile; a late answer must not land on it.
    if (props.id === id) loaded.value = fetched
  } catch (e) {
    if (props.id === id) loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

/** Focus the panel heading when it opens or switches project, so keyboard and screen reader users land in it. */
async function focusHeading(): Promise<void> {
  await nextTick()
  heading.value?.focus()
}

onMounted(async () => {
  await load()
  await focusHeading()
})
watch(
  () => props.id,
  async () => {
    await load()
    await focusHeading()
  },
)
// A deep link can open the panel before the board has loaded; look the project up once the list is there.
watch(
  () => props.projects === null,
  () => load(),
)

/** Keep a fetched (archived) project current too; the board only holds active ones. */
function onSaved(saved: Project): void {
  if (loaded.value?.id === saved.id) loaded.value = saved
  emit('saved', saved)
}

/** On the task board the panel shows a link back instead of "Taken openen". */
const route = useRoute()
const onTaskBoard = computed(() => route.name === 'project-tasks')

async function onArchive(): Promise<void> {
  const current = project.value
  if (current === null) return
  const archived = await archiving.attempt(() => archiveProject(current.id))
  if (archived !== null) emit('archived', archived)
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="paneel-titel"
  >
    <div class="panel-head">
      <h2
        id="paneel-titel"
        ref="heading"
        tabindex="-1"
      >
        {{ id === undefined ? 'Nieuw project' : project ? (isMember ? project.code : `${project.code} bewerken`) : 'Project' }}
      </h2>
      <RouterLink
        :to="{ name: 'projects' }"
        class="close"
        aria-label="Paneel sluiten"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="20"
          height="20"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
        ><path d="M6 6l12 12M18 6L6 18" /></svg>
      </RouterLink>
    </div>

    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      {{ loadError }}
    </p>
    <p
      v-else-if="id !== undefined && project === null"
      class="hint"
    >
      Project laden…
    </p>
    <template v-else>
      <p
        v-if="project?.archived_at"
        class="hint"
      >
        Dit project is gearchiveerd. Zet het terug via het archief.
      </p>
      <!-- A member reads the project and adds tasks; changing it is the owner's (ADR 0026). -->
      <div
        v-if="isMember && project"
        class="summary"
      >
        <p class="status">
          {{ project.name }} · {{ projectStatusLabels[project.status] }}
        </p>
        <p
          v-if="project.description"
          class="description"
        >
          {{ project.description }}
        </p>
      </div>
      <ProjectForm
        v-else
        :key="project?.id ?? 'nieuw'"
        :project="project"
        @saved="onSaved"
      />
      <section
        v-if="project"
        class="tasks"
        aria-labelledby="taken-titel"
      >
        <h3 id="taken-titel">
          Taken
        </h3>
        <p class="hint">
          {{ project.tasks_total === 0 ? 'Nog geen taken. Zonder taken stel je de voortgang zelf in.' : `${String(project.tasks_done)}/${String(project.tasks_total)} afgerond${project.tasks_doing > 0 ? `, ${String(project.tasks_doing)} bezig` : ''}` }}
        </p>
        <RouterLink
          v-if="!onTaskBoard"
          :to="{ name: 'project-tasks', params: { id: project.id } }"
          class="btn btn-primary open-tasks"
        >
          Taken openen
        </RouterLink>
        <RouterLink
          v-else
          :to="{ name: 'project', params: { id: project.id } }"
          class="btn btn-secondary open-tasks"
        >
          Terug naar het projectbord
        </RouterLink>
      </section>
      <ProjectActivity
        v-if="project?.github_repo && !isMember"
        :key="`activiteit-${project.id}-${project.github_repo}-${project.github_sync_attempted_at ?? ''}`"
        :project-id="project.id"
        :issue-sync-at="project.github_sync_attempted_at"
        @loaded="emit('activity', $event)"
      />
      <div
        v-if="project && !project.archived_at && !isMember"
        class="archive"
      >
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="archiving.busy.value"
          @click="onArchive"
        >
          Archiveren
        </button>
        <p
          v-if="archiving.error.value"
          class="form-error"
          role="alert"
        >
          Archiveren mislukt: {{ archiving.error.value }}
        </p>
      </div>
      <p
        v-if="project"
        class="hint"
      >
        Laatst gewijzigd {{ formatDateTime(project.updated_at) }}
      </p>
    </template>
  </aside>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: 1.125rem;
}

/* Focus is moved here by script for screen readers; the heading is not a control, so no focus ring. */
h2:focus {
  outline: none;
}

.close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
}

.summary {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.summary p {
  margin: 0;
}

.description {
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.tasks {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.tasks h3 {
  margin: 0;
  font-size: 1rem;
}

.open-tasks {
  display: inline-flex;
  align-items: center;
  margin-left: auto;
  text-decoration: none;
}

.archive {
  display: flex;
  flex-direction: column;
  gap: 6px;
  align-items: flex-start;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}
</style>
