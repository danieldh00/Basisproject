<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { listArchivedTasks, restoreTask, type Task } from '@/api/tasks'
import { formatDateTime } from '@/format'

/**
 * The archive of a project's task board (ADR 0039): done tasks that left the board, by hand or a day after they were
 * done. Most recently done first; "Terugzetten" puts a task back on the board (still done). Emits `restored`, so the
 * board reloads.
 */
const props = defineProps<{ projectId: string }>()
const emit = defineEmits<{ restored: [] }>()

const tasks = ref<Task[] | null>(null)
const error = ref<string | null>(null)
const busyId = ref<string | null>(null)

async function load(): Promise<void> {
  try {
    tasks.value = await listArchivedTasks(props.projectId)
    error.value = null
  } catch (e) {
    error.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(load)

async function onRestore(task: Task): Promise<void> {
  if (busyId.value !== null) return
  busyId.value = task.id
  try {
    await restoreTask(props.projectId, task.id)
    tasks.value = (tasks.value ?? []).filter((t) => t.id !== task.id)
    emit('restored')
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    error.value = e.userMessage
  } finally {
    busyId.value = null
  }
}
</script>

<template>
  <section
    class="task-archive"
    aria-labelledby="archief-titel"
  >
    <h3 id="archief-titel">
      Archief
    </h3>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <p
      v-if="tasks === null && error === null"
      class="hint"
    >
      Archief laden…
    </p>
    <p
      v-else-if="tasks?.length === 0"
      class="hint"
    >
      Het archief is leeg.
    </p>
    <ul
      v-else-if="tasks"
      class="rows"
    >
      <li
        v-for="task in tasks"
        :key="task.id"
        class="row"
      >
        <span class="title">{{ task.title }}</span>
        <span
          v-if="task.done_at"
          class="hint when"
        >Klaar {{ formatDateTime(task.done_at) }}</span>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="busyId === task.id"
          :aria-label="`Terugzetten: ${task.title}`"
          @click="onRestore(task)"
        >
          Terugzetten
        </button>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.task-archive {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

h3 {
  margin: 0;
  font-size: var(--text-base);
}

.rows {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
  list-style: none;
}

.row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  padding: 6px 0;
  border-top: 1px solid var(--color-border);
}

.row:first-child {
  border-top: 0;
}

.title {
  flex: 1 1 200px;
  min-width: 0;
  overflow-wrap: anywhere;
}

.when {
  font-variant-numeric: tabular-nums;
}
</style>
