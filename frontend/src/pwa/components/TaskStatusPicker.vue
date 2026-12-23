<script setup lang="ts">
import { computed, watch } from 'vue'

import { listTasks, taskStatusLabels, taskStatuses, updateTask, type TaskStatus } from '@/api/tasks'
import { useSubmit } from '@/composables/useSubmit'

import { clientFor } from '../client'
import { useLive } from '../live'
import { offline } from '../state'

/**
 * The board column of a task, to change it from the conversation. Only for the owner. Nothing shows for a task that is
 * not on the board (archived) or that follows a GitHub issue.
 */
const props = defineProps<{ projectId: string; taskId: string; reportStatus: string }>()
const emit = defineEmits<{ changed: [] }>()

const client = clientFor('projects')
const board = useLive(() => listTasks(props.projectId, client))
const { busy, error, run } = useSubmit()

const task = computed(() => board.data.value?.tasks.find((item) => item.id === props.taskId && item.github_issue_number === null) ?? null)

// A reply or a verdict can move the task to another column.
watch(() => props.reportStatus, () => void board.reload())

async function setStatus(next: TaskStatus): Promise<void> {
  if (offline.value || task.value === null || next === task.value.status) return
  if (!(await run(() => updateTask(props.projectId, props.taskId, { status: next }, client)))) return
  await board.reload()
  emit('changed')
}
</script>

<template>
  <div
    v-if="task"
    class="segmented"
    role="group"
    aria-label="Status van deze taak"
  >
    <button
      v-for="option in taskStatuses"
      :key="option"
      type="button"
      :aria-pressed="task.status === option"
      :disabled="busy || offline"
      @click="setStatus(option)"
    >
      {{ taskStatusLabels[option] }}
    </button>
  </div>
  <p
    v-if="error"
    class="form-error"
    role="alert"
  >
    {{ error }}
  </p>
</template>
