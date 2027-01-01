<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { onBeforeRouteLeave, RouterLink } from 'vue-router'

import { fetchProject } from '@/api/projects'
import { createTask, listTasks, taskStatusLabels, taskStatuses, updateTask, type ReportCard, type Task, type TaskStatus } from '@/api/tasks'
import MarkdownText from '@/components/common/MarkdownText.vue'
import { useSubmit } from '@/composables/useSubmit'
import { session } from '@/session'

import ClampText from '../components/ClampText.vue'
import TaskLabels from '../components/TaskLabels.vue'
import { clientFor } from '../client'
import { useLive } from '../live'
import { lastBoard, rememberBoard } from '../board'
import { scrollPosition, scrollToPosition } from '../scroll'
import { hasPart, offline, useDirty } from '../state'
import { TABLET, useMedia } from '../tablet'
import { taskDetails, taskSections, taskStatusToShow, taskSummary } from '../taskText'

/**
 * Project (ADR 0053): the task board one status at a time. The owner ticks tasks off and moves them; a member can read
 * and add tasks, as on the desktop. A tap on a task opens its conversation; the sheet with only the text is for who may not
 * open the Taken part. The action bar above the tab bar adds a task to the status you are looking at; on a tablet, where
 * all of them are in view, to the first.
 */
const props = defineProps<{ id: string }>()
const client = clientFor('projects')
const project = useLive(() => fetchProject(props.id, client))
const board = useLive(() => listTasks(props.id, client), 30_000)
const { busy, error, run } = useSubmit()

const canEdit = computed(() => session.user?.role === 'owner')
// Back from a conversation: the same column and place in the list as before.
const returned = lastBoard(props.id)
const status = ref<TaskStatus>(returned?.status ?? 'todo')
onBeforeRouteLeave((to) => {
  if (to.name === 'report') rememberBoard({ projectId: props.id, status: status.value, top: scrollPosition() })
})
if (returned !== null) {
  const stop = watch(board.data, (data) => {
    if (data === null) return
    stop()
    void nextTick(() => {
      scrollToPosition(returned.top)
    })
  })
}
const title = ref('')
useDirty(() => title.value.trim() !== '')

// A phone shows one status at a time, a tablet the whole board.
const wide = useMedia(TABLET)
const columns = computed(() =>
  (wide.value ? taskStatuses : [status.value]).map((column) => ({ status: column, tasks: (board.data.value?.tasks ?? []).filter((task) => task.status === column && task.archived_at === null) })),
)
const cardOf = (task: Task): ReportCard | null => (task.report_id === null ? null : (board.data.value?.reports[task.report_id] ?? null))
const sectionOf = (task: Task): string | null => board.data.value?.sections.find((section) => section.id === task.section_id)?.name ?? null
const counts = computed(() => {
  const result: Record<TaskStatus, number> = { todo: 0, doing: 0, waiting: 0, done: 0 }
  for (const task of board.data.value?.tasks ?? []) if (task.archived_at === null) result[task.status] += 1
  return result
})

async function add(): Promise<void> {
  const value = title.value.trim()
  if (value === '' || offline.value) return
  const ok = await run(() => createTask(props.id, { title: value, status: wide.value || status.value === 'done' ? 'todo' : status.value }, client))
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

// The detail sheet, only without the Taken part: the full text and the status of one task. Found by id, so a live refresh updates it.
const openId = ref<string | null>(null)
const closeButton = ref<HTMLButtonElement | null>(null)
const opened = computed(() => (board.data.value?.tasks ?? []).find((task) => task.id === openId.value) ?? null)
const sections = computed(() => taskSections(opened.value?.description ?? null))
const doneCount = computed(() => counts.value.done)
const totalCount = computed(() => counts.value.todo + counts.value.doing + counts.value.waiting + counts.value.done)
const percent = computed(() => (totalCount.value === 0 ? 0 : Math.round((doneCount.value / totalCount.value) * 100)))

watch(opened, (task) => {
  if (task !== null) void nextTick(() => closeButton.value?.focus())
})

/** With the Taken part the row is a link to the conversation. */
function onOpen(task: Task): void {
  if (task.report_id === null || !hasPart('reports')) openId.value = task.id
}

function onKey(event: KeyboardEvent): void {
  if (event.key === 'Escape') openId.value = null
}

function setStatus(task: Task, next: TaskStatus): void {
  if (next !== task.status) void change(task, { status: next })
}
</script>

<template>
  <main class="page wide with-actionbar">
    <h1 v-if="project.data.value">
      {{ project.data.value.name }}
    </h1>
    <ClampText
      v-if="project.data.value?.description"
      class="hint"
      :lines="3"
    >
      <MarkdownText :text="project.data.value.description" />
    </ClampText>
    <div
      v-if="!wide"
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
    <div
      v-if="totalCount > 0"
      class="progress"
    >
      <div class="progress-meta">
        <span>{{ doneCount }} van {{ totalCount }} klaar</span>
        <span>{{ percent }}%</span>
      </div>
      <div
        class="progress-track"
        role="progressbar"
        aria-label="Voortgang"
        :aria-valuenow="percent"
        aria-valuemin="0"
        aria-valuemax="100"
      >
        <div
          class="progress-fill"
          :style="{ width: `${percent}%` }"
        />
      </div>
    </div>
    <div class="board">
      <section
        v-for="column in columns"
        :key="column.status"
        class="column"
        :aria-label="taskStatusLabels[column.status]"
      >
        <h2 v-if="wide">
          {{ taskStatusLabels[column.status] }} <span class="hint">{{ column.tasks.length }}</span>
        </h2>
        <ul
          v-if="column.tasks.length > 0"
          class="tasklist"
        >
          <li
            v-for="task in column.tasks"
            :key="task.id"
            class="taskrow"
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
                class="circle"
                :class="{ on: task.done }"
              />
            </button>
            <component
              :is="task.report_id !== null && hasPart('reports') ? RouterLink : 'button'"
              v-bind="task.report_id !== null && hasPart('reports') ? { to: { name: 'report', params: { id: task.report_id } } } : { type: 'button' }"
              class="open"
              @click="onOpen(task)"
            >
              <span class="title">{{ task.title }}</span>
              <span
                v-if="task.description"
                class="summary"
              >{{ taskSummary(task.description) }}</span>
              <TaskLabels
                :status="taskStatusToShow(cardOf(task)?.status ?? null)"
                :approved="cardOf(task)?.approved === true"
                :waiting="cardOf(task) ?? { waiting_on: null, reporter: null }"
                :details="taskDetails(task, cardOf(task)?.code ?? null, sectionOf(task))"
              />
            </component>
            <span
              class="chev"
              aria-hidden="true"
            >›</span>
          </li>
        </ul>
        <p
          v-if="board.data.value && column.tasks.length === 0"
          class="hint"
        >
          Geen taken met deze status.
        </p>
      </section>
    </div>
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
    <Teleport to="body">
      <div
        v-if="opened"
        class="sheet-backdrop"
        @click.self="openId = null"
        @keydown="onKey"
      >
        <div
          class="sheet"
          role="dialog"
          aria-modal="true"
          :aria-label="opened.title"
        >
          <div class="sheet-head">
            <span class="pill">{{ taskStatusLabels[opened.status] }}</span>
            <button
              ref="closeButton"
              type="button"
              class="btn sheet-close"
              @click="openId = null"
            >
              Sluiten
            </button>
          </div>
          <h2 class="sheet-title">
            {{ opened.title }}
          </h2>
          <section
            v-for="(section, index) in sections"
            :key="index"
            class="sheet-section"
          >
            <h3 v-if="section.heading">
              {{ section.heading }}
            </h3>
            <MarkdownText :text="section.body" />
          </section>
          <template v-if="canEdit && opened.github_issue_number === null">
            <h3>Status</h3>
            <div
              class="segmented"
              role="group"
              aria-label="Status van deze taak"
            >
              <button
                v-for="option in taskStatuses"
                :key="option"
                type="button"
                :aria-pressed="opened.status === option"
                :disabled="busy || offline"
                @click="setStatus(opened, option)"
              >
                {{ taskStatusLabels[option] }}
              </button>
            </div>
          </template>
        </div>
      </div>
    </Teleport>
  </main>
</template>

<style scoped>
.column {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}

.progress {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.progress-meta {
  display: flex;
  justify-content: space-between;
  color: var(--color-text-muted);
  font-size: var(--text-sm);
}

.progress-track {
  height: 6px;
  overflow: hidden;
  border-radius: 3px;
  background: var(--color-column);
}

.progress-fill {
  height: 100%;
  background: var(--color-ok);
}

.tasklist {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
  overflow: hidden;
  list-style: none;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.taskrow {
  display: flex;
  align-items: center;
  gap: 4px;
  min-height: 60px;
  padding: 4px 12px 4px 4px;
  border-bottom: 1px solid var(--color-border);
}

.taskrow:last-child {
  border-bottom: 0;
}

.check {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--target-min);
  height: var(--target-min);
  border: 0;
  background: transparent;
}

.circle {
  display: block;
  width: 26px;
  height: 26px;
  border: 2px solid var(--color-border-strong);
  border-radius: 50%;
}

.circle.on {
  border-color: var(--color-ok);
  background: var(--color-ok) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='%231a2234' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3 8.5l3.2 3L13 4.5'/%3E%3C/svg%3E") center / 16px no-repeat;
}

.open {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  min-height: var(--target-min);
  padding: 6px 4px;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: left;
  text-decoration: none;
}

.open .title {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  overflow: hidden;
  font-weight: 500;
  overflow-wrap: anywhere;
}

.open .summary {
  overflow: hidden;
  color: var(--color-text-muted);
  font-size: var(--text-sm);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.chev {
  flex: none;
  color: var(--color-border-strong);
  font-size: var(--text-xl);
}

.sheet-backdrop {
  position: fixed;
  z-index: 60;
  inset: 0;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: var(--color-backdrop);
}

.sheet {
  display: flex;
  flex-direction: column;
  gap: 12px;
  width: 100%;
  max-width: 640px;
  max-height: 85dvh;
  overflow-y: auto;
  padding: 16px 18px calc(var(--safe-bottom, 0px) + 24px);
  border-radius: var(--radius-md) var(--radius-md) 0 0;
  background: var(--color-surface);
  color: var(--color-text);
  font-family: var(--font-sans);
}

.sheet-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.sheet-close {
  min-height: 40px;
  padding: 0 14px;
}

.sheet-title {
  font-size: var(--text-lg);
  line-height: 1.3;
  overflow-wrap: anywhere;
}

.sheet h3 {
  color: var(--color-text-muted);
  font-size: var(--text-xs);
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.sheet-section {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

@media (width >= 744px) and (height >= 600px) {
  .board {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 20px 16px;
  }

  .sheet-backdrop {
    align-items: center;
  }

  .sheet {
    padding-bottom: 24px;
    border-radius: var(--radius-pill);
  }
}

@media (width >= 1200px) and (height >= 600px) {
  .board {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
}
</style>
