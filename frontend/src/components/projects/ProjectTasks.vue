<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchProject, githubSyncErrorLabels, startGithubSync, type Project } from '@/api/projects'
import { createTask, deleteTask, listTasks, updateTask, type Task } from '@/api/tasks'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

import { buildProjectPrompt } from './prompt'

/**
 * Task list of one project in the side panel (P1b, design "Taken A"): add with Enter, tick off, delete.
 * "Prompt genereren" copies the project and its tasks as a Markdown prompt (P1c).
 * With a linked repository, issue tasks follow GitHub and are read-only here (P1d, ADR 0017).
 * Open tasks first, done ones below; both in list order. Emits `changed` after every change, so the
 * panel can reload the project (progress follows done/total).
 */
const props = defineProps<{ project: Project }>()
const projectId = computed(() => props.project.id)
const emit = defineEmits<{ changed: [] }>()

const tasks = ref<Task[] | null>(null)
const loadError = ref<string | null>(null)
const newTitle = ref('')
const adding = useSubmit()
/** Errors of ticking off or deleting; one message for the whole list. */
const rowError = ref<string | null>(null)
const busyIds = ref(new Set<string>())

const ordered = computed(() => {
  const list = tasks.value ?? []
  return [...list.filter((t) => !t.done), ...list.filter((t) => t.done)]
})
const doneCount = computed(() => (tasks.value ?? []).filter((t) => t.done).length)

/** Result of the last copy, read out by the live region. */
const copyStatus = ref('')
/** Shown when the clipboard is unavailable (no permission, insecure context): the owner copies by hand. */
const manualPrompt = ref<string | null>(null)
const manualField = ref<HTMLTextAreaElement | null>(null)

async function onCopyPrompt(): Promise<void> {
  const prompt = buildProjectPrompt(props.project, ordered.value)
  manualPrompt.value = null
  try {
    await navigator.clipboard.writeText(prompt)
    copyStatus.value = 'Prompt gekopieerd naar het klembord.'
  } catch {
    manualPrompt.value = prompt
    copyStatus.value = 'Kopiëren lukte niet. Selecteer de tekst hieronder en kopieer hem zelf.'
    await nextTick()
    manualField.value?.focus()
    manualField.value?.select()
  }
}

async function loadTasks(): Promise<void> {
  try {
    tasks.value = await listTasks(projectId.value)
    loadError.value = null
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(loadTasks)

const SYNC_POLL_MS = 2000
const SYNC_POLL_TRIES = 15
const syncing = ref(false)
const syncMessage = ref<string | null>(null)
/** Stops a running poll when the panel closes or switches project. */
let unmounted = false
onUnmounted(() => {
  unmounted = true
})
/** A function, so the check is re-read after every await (a plain flag would look constant to the type checker). */
const gone = (): boolean => unmounted

function issueUrl(task: Task): string | null {
  const repo = props.project.github_repo
  return repo === null || task.github_issue_number === null ? null : `https://github.com/${repo}/issues/${String(task.github_issue_number)}`
}

/**
 * "Nu synchroniseren": the queue runs the sync, so reload the project until its last attempt changes (set by
 * every run, also a failed one), then reload the tasks. Stops after about 30 seconds; the scheduler syncs every 5 minutes anyway.
 */
async function onSync(): Promise<void> {
  if (syncing.value) return
  syncing.value = true
  syncMessage.value = null
  const before = props.project
  try {
    await startGithubSync(before.id)
    for (let i = 0; i < SYNC_POLL_TRIES; i++) {
      await new Promise((resolve) => setTimeout(resolve, SYNC_POLL_MS))
      if (gone()) return
      const now = await fetchProject(before.id)
      if (gone()) return
      if (now.github_sync_attempted_at !== before.github_sync_attempted_at) {
        await loadTasks()
        emit('changed')
        return
      }
    }
    syncMessage.value = 'De synchronisatie loopt nog. De lijst werkt zichzelf bij binnen 5 minuten.'
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    syncMessage.value = `Synchroniseren mislukt: ${e.userMessage}`
  } finally {
    syncing.value = false
  }
}

async function onAdd(): Promise<void> {
  const title = newTitle.value.trim()
  if (title === '') return
  const created = await adding.attempt(() => createTask(projectId.value, title))
  if (created === null) return
  tasks.value = [...(tasks.value ?? []), created]
  newTitle.value = ''
  emit('changed')
}

/** Runs a row action once at a time per task and reports failures in one place. */
async function rowAction(task: Task, action: () => Promise<void>): Promise<void> {
  if (busyIds.value.has(task.id)) return
  busyIds.value.add(task.id)
  rowError.value = null
  try {
    await action()
    emit('changed')
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    rowError.value = e.userMessage
  } finally {
    busyIds.value.delete(task.id)
  }
}

function onToggle(task: Task): Promise<void> {
  return rowAction(task, async () => {
    const updated = await updateTask(projectId.value, task.id, { done: !task.done })
    tasks.value = (tasks.value ?? []).map((t) => (t.id === updated.id ? updated : t))
  })
}

function onDelete(task: Task): Promise<void> {
  return rowAction(task, async () => {
    await deleteTask(projectId.value, task.id)
    tasks.value = (tasks.value ?? []).filter((t) => t.id !== task.id)
  })
}
</script>

<template>
  <section
    class="tasks"
    aria-labelledby="taken-titel"
  >
    <div class="tasks-head">
      <h3 id="taken-titel">
        Taken
      </h3>
      <span
        v-if="tasks && tasks.length > 0"
        class="hint"
      >{{ doneCount }}/{{ tasks.length }} afgerond</span>
      <button
        type="button"
        class="btn btn-secondary prompt"
        :disabled="tasks === null"
        @click="onCopyPrompt"
      >
        Prompt genereren
      </button>
    </div>
    <p
      class="hint"
      role="status"
    >
      {{ copyStatus }}
    </p>
    <textarea
      v-if="manualPrompt !== null"
      ref="manualField"
      class="input manual"
      readonly
      rows="8"
      aria-label="Prompt om te kopiëren"
      :value="manualPrompt"
    />

    <div
      v-if="project.github_repo"
      class="github"
    >
      <p class="hint">
        GitHub: <a
          :href="`https://github.com/${project.github_repo}/issues`"
          target="_blank"
          rel="noopener noreferrer"
        >{{ project.github_repo }}</a>
        <template v-if="project.github_synced_at">
          · bijgewerkt {{ formatDateTime(project.github_synced_at) }}
        </template>
        <template v-else-if="!project.github_sync_error">
          · nog niet gesynchroniseerd
        </template>
      </p>
      <p
        v-if="project.github_sync_error"
        class="form-error"
      >
        {{ githubSyncErrorLabels[project.github_sync_error] }}
      </p>
      <p
        v-if="syncMessage"
        class="form-error"
        role="alert"
      >
        {{ syncMessage }}
      </p>
      <button
        type="button"
        class="btn-link"
        :disabled="syncing"
        @click="onSync"
      >
        {{ syncing ? 'Bezig met synchroniseren…' : 'Nu synchroniseren' }}
      </button>
    </div>

    <form
      class="add"
      novalidate
      @submit.prevent="onAdd"
    >
      <input
        id="task-new"
        v-model="newTitle"
        class="input"
        type="text"
        maxlength="500"
        autocomplete="off"
        aria-label="Nieuwe taak"
        placeholder="Nieuwe taak"
        :aria-invalid="adding.fieldError('title') ? 'true' : undefined"
        :aria-describedby="adding.error.value ? 'task-new-error' : undefined"
      >
      <button
        type="submit"
        class="btn btn-secondary"
        :disabled="adding.busy.value || newTitle.trim() === ''"
      >
        Toevoegen
      </button>
    </form>
    <p
      v-if="adding.error.value"
      id="task-new-error"
      class="form-error"
      role="alert"
    >
      {{ adding.fieldError('title') ?? adding.error.value }}
    </p>

    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Taken laden mislukt: {{ loadError }}
    </p>
    <p
      v-else-if="tasks === null"
      class="hint"
    >
      Taken laden…
    </p>
    <p
      v-else-if="tasks.length === 0"
      class="hint"
    >
      Nog geen taken. Zonder taken stel je de voortgang zelf in.
    </p>
    <ul
      v-else
      class="list"
    >
      <li
        v-for="task in ordered"
        :key="task.id"
        :class="{ done: task.done }"
      >
        <input
          :id="`task-${task.id}`"
          type="checkbox"
          class="check"
          :checked="task.done"
          :disabled="busyIds.has(task.id) || task.github_issue_number !== null"
          :aria-describedby="task.github_issue_number !== null ? 'taken-github-uitleg' : undefined"
          @change="onToggle(task)"
        >
        <label
          :for="`task-${task.id}`"
          class="title"
        >{{ task.title }}</label>
        <a
          v-if="issueUrl(task)"
          class="issue"
          :href="issueUrl(task) ?? undefined"
          target="_blank"
          rel="noopener noreferrer"
          :aria-label="`GitHub-issue #${String(task.github_issue_number)} openen`"
        >#{{ task.github_issue_number }}</a>
        <span
          v-else-if="task.github_issue_number !== null"
          class="issue"
        >#{{ task.github_issue_number }}</span>
        <button
          v-if="task.github_issue_number === null"
          type="button"
          class="remove"
          :aria-label="`Taak verwijderen: ${task.title}`"
          :disabled="busyIds.has(task.id)"
          @click="onDelete(task)"
        >
          <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            width="16"
            height="16"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
          ><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
      </li>
    </ul>
    <p
      v-if="tasks?.some((t) => t.github_issue_number !== null)"
      id="taken-github-uitleg"
      class="hint"
    >
      Taken met een #nummer volgen GitHub: sluit of heropen het issue daar.
    </p>
    <p
      v-if="rowError"
      class="form-error"
      role="alert"
    >
      {{ rowError }}
    </p>
  </section>
</template>

<style scoped>
.tasks {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.tasks-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
}

.prompt {
  margin-left: auto;
}

.manual {
  min-height: 160px;
  padding: 10px 12px;
  font-size: 0.8125rem;
  resize: vertical;
}

[role='status']:empty {
  display: none;
}

h3 {
  margin: 0;
  font-size: 1rem;
}

.add {
  display: flex;
  gap: 8px;
}

.add .input {
  flex: 1 1 auto;
  min-width: 0;
}

.list {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
  list-style: none;
}

.list li {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
  border-bottom: 1px solid var(--color-border);
}

.check {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.title {
  flex: 1 1 auto;
  min-width: 0;
  padding: 10px 0;
  line-height: 1.35;
  overflow-wrap: anywhere;
  cursor: pointer;
}

.done .title {
  color: var(--color-text-muted);
  text-decoration: line-through;
}

.github {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 12px;
}

.github a {
  color: inherit;
}

.issue {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 24px;
  min-height: 24px;
  flex: none;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--color-text-muted);
}

/* Issue tasks have no delete button; keep their row height equal to the others. */
.list li:has(.issue) {
  padding-right: 8px;
}

.remove {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border: 0;
  border-radius: var(--radius-sm);
  background: none;
  color: var(--color-text-muted);
  cursor: pointer;
}

.remove:hover {
  color: var(--color-danger);
}
</style>
