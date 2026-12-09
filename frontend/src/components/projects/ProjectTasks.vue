<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import type { Project } from '@/api/projects'
import { createTask, deleteTask, listTasks, updateTask, type Task } from '@/api/tasks'
import { useSubmit } from '@/composables/useSubmit'

import GithubSyncStatus from './GithubSyncStatus.vue'
import PromptButton from './PromptButton.vue'
import TaskItem from './TaskItem.vue'

/**
 * Task list of one project in the side panel (P1b, design "Taken A"): add with Enter, tick off, delete.
 * Open tasks first, done ones below; both in list order. Emits `changed` after every change, so the
 * panel can reload the project (progress follows done/total). Prompt (P1c) and GitHub status (P1d) are
 * their own components.
 */
/** `readonly`: a member adds tasks, nothing else (ADR 0026). */
const props = defineProps<{ project: Project; readonly?: boolean }>()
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
/** The project narrowed to one with a repository, for the GitHub status. */
const linked = computed(() => {
  const repo = props.project.github_repo
  return repo === null ? null : { ...props.project, github_repo: repo }
})

async function loadTasks(): Promise<void> {
  try {
    tasks.value = await listTasks(projectId.value)
    loadError.value = null
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(loadTasks)

async function onSynced(): Promise<void> {
  await loadTasks()
  emit('changed')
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
      <PromptButton
        v-if="!readonly"
        :project="project"
        :tasks="tasks === null ? null : ordered"
        :loading="tasks === null && loadError === null"
      />
    </div>

    <GithubSyncStatus
      v-if="linked && !readonly"
      :project="linked"
      @synced="onSynced"
    />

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
      <TaskItem
        v-for="task in ordered"
        :key="task.id"
        :task="task"
        :repo="project.github_repo"
        :busy="busyIds.has(task.id)"
        :readonly="readonly"
        described-by="taken-github-uitleg"
        @toggle="onToggle(task)"
        @remove="onDelete(task)"
      />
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
</style>
