<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchProject } from '@/api/projects'
import { createTask, listTasks, taskStatusLabels, taskStatuses, updateTask, type Task, type TaskStatus } from '@/api/tasks'
import { useSubmit } from '@/composables/useSubmit'
import { session } from '@/session'

import ClampText from '../components/ClampText.vue'
import { clientFor } from '../client'
import { useLive } from '../live'
import { offline, useDirty } from '../state'

/**
 * Project (ADR 0053): the task board one status at a time. The owner ticks tasks off and moves them; a member can read
 * and add tasks, as on the desktop. The action bar above the tab bar adds a task to the status you are looking at.
 */
const props = defineProps<{ id: string }>()
const client = clientFor('projects')
const project = useLive(() => fetchProject(props.id, client))
const board = useLive(() => listTasks(props.id, client), 30_000)
const { busy, error, run } = useSubmit()

const canEdit = computed(() => session.user?.role === 'owner')
const status = ref<TaskStatus>('todo')
const title = ref('')
useDirty(() => title.value.trim() !== '')

const tasks = computed(() => (board.data.value?.tasks ?? []).filter((task) => task.status === status.value && task.archived_at === null))
const counts = computed(() => {
  const result: Record<TaskStatus, number> = { todo: 0, doing: 0, waiting: 0, done: 0 }
  for (const task of board.data.value?.tasks ?? []) if (task.archived_at === null) result[task.status] += 1
  return result
})

async function add(): Promise<void> {
  const value = title.value.trim()
  if (value === '' || offline.value) return
  const ok = await run(() => createTask(props.id, { title: value, status: status.value === 'done' ? 'todo' : status.value }, client))
  if (!ok) return
  title.value = ''
  await board.reload()
  await project.reload()
}

async function change(task: Task, input: { done: boolean } | { status: TaskStatus }): Promise<void> {
  if (offline.value) return
  const ok = await run(() => updateTask(props.id, task.id, input, client))
  if (ok) await Promise.all([board.reload(), project.reload()])
}

function onStatus(task: Task, event: Event): void {
  const value = (event.target as HTMLSelectElement).value
  const next = taskStatuses.find((candidate) => candidate === value)
  if (next !== undefined) void change(task, { status: next })
}
</script>

<template>
  <main class="page with-actionbar">
    <h1 v-if="project.data.value">
      {{ project.data.value.name }}
    </h1>
    <ClampText
      v-if="project.data.value?.description"
      class="hint"
      :lines="3"
    >
      {{ project.data.value.description }}
    </ClampText>
    <div
      class="segmented"
      role="group"
      aria-label="Status"
    >
      <button
        v-for="option in taskStatuses"
        :key="option"
        type="button"
        :aria-pressed="status === option"
        @click="status = option"
      >
        {{ taskStatusLabels[option] }} {{ counts[option] }}
      </button>
    </div>
    <p
      v-if="board.error.value && board.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ board.error.value }}
    </p>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <ul class="list">
      <li
        v-for="task in tasks"
        :key="task.id"
        class="row"
      >
        <button
          v-if="canEdit"
          type="button"
          class="check"
          :aria-label="task.done ? `${task.title} weer openen` : `${task.title} afronden`"
          :disabled="busy || offline || task.github_issue_number !== null"
          @click="change(task, { done: !task.done })"
        >
          <span
            class="box"
            :class="{ on: task.done }"
          />
        </button>
        <span class="grow">
          <span class="title">{{ task.title }}</span>
          <span
            v-if="task.description"
            class="meta clamp-2"
          >{{ task.description }}</span>
          <span
            v-if="task.report_id"
            class="meta"
          >
            <RouterLink :to="{ name: 'report', params: { id: task.report_id } }">Melding bekijken</RouterLink>
          </span>
        </span>
        <select
          v-if="canEdit && task.github_issue_number === null"
          class="status-select"
          :value="task.status"
          :aria-label="`Status van ${task.title}`"
          :disabled="busy || offline"
          @change="onStatus(task, $event)"
        >
          <option
            v-for="option in taskStatuses"
            :key="option"
            :value="option"
          >
            {{ taskStatusLabels[option] }}
          </option>
        </select>
      </li>
    </ul>
    <p
      v-if="board.data.value && tasks.length === 0"
      class="hint"
    >
      Geen taken met deze status.
    </p>
    <form
      class="actionbar"
      @submit.prevent="add"
    >
      <input
        v-model="title"
        class="input"
        placeholder="Nieuwe taak"
        aria-label="Nieuwe taak"
        maxlength="500"
        enterkeyhint="send"
      >
      <button
        type="submit"
        class="btn primary"
        :disabled="busy || offline || title.trim() === ''"
      >
        Toevoegen
      </button>
    </form>
  </main>
</template>

<style scoped>
.check {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--target-min);
  height: var(--target-min);
  margin: -8px 0 -8px -10px;
  border: 0;
  background: transparent;
}

.box {
  display: block;
  width: 24px;
  height: 24px;
  border: 2px solid var(--color-border-strong);
  border-radius: 7px;
}

.box.on {
  border-color: var(--color-accent);
  background: var(--color-accent);
}

.status-select {
  flex: none;
  max-width: 96px;
  min-height: 40px;
  border: 1px solid var(--color-border-strong);
  border-radius: 8px;
  background: var(--color-surface);
  font: inherit;
  font-size: 16px;
}
</style>
