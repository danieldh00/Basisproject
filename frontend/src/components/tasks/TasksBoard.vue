<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import type { Project } from '@/api/projects'
import {
  archiveDoneTasks,
  archiveTask,
  createSection,
  createTask,
  deleteSection,
  deleteTask,
  listTasks,
  moveTask,
  sectionsFromPrefixes,
  updateSection,
  taskStatusLabels,
  updateTask,
  type ReportCard,
  type Task,
  type TaskSection,
  type TaskStatus,
} from '@/api/tasks'
import GithubSyncStatus from '@/components/projects/GithubSyncStatus.vue'

import TaskArchive from './TaskArchive.vue'
import TaskChips from './TaskChips.vue'
import TaskColumn from './TaskColumn.vue'
import { columnsOf, fitsChip, prefixedCount, sectionNames, statusColumnsOf, type ChipFacts, type Settle, type TaskChange, type TaskChip } from './task-board'

/**
 * Task board of one project (ADR 0031): every task is its own card. Two views of the same cards: per status
 * (Te doen, Bezig, Wacht, Klaar; the section is the small heading on the card) or per section (the status is the
 * heading). Sits on the full width of the project page (ADR 0036). Emits `changed` after every change to
 * tasks, so the project's progress follows. A failed action shows one message for the board; a form in a card or column
 * shows its own and keeps what was typed.
 * `readonly` (members, ADR 0026): read and add tasks only.
 * Done tasks leave the board (ADR 0039): "Klaar" shows the last five and folds the rest; a card or "Afgeronde
 * archiveren" takes them off the board, and the server archives them a day after they were done. "Archief" shows them.
 */
const props = defineProps<{ project: Project; readonly?: boolean; version?: number }>()
const emit = defineEmits<{ changed: [] }>()
const projectId = computed(() => props.project.id)

const tasks = ref<Task[] | null>(null)
const sections = ref<TaskSection[]>([])
/** Card details of the reports on this board (ADR 0033), by report id. */
const reports = ref<Record<string, ReportCard>>({})
const loadError = ref<string | null>(null)
const actionError = ref<string | null>(null)
const busyIds = ref(new Set<string>())
const dragged = ref<Task | null>(null)

type View = 'status' | 'section'
const VIEW_KEY = 'takenbord-weergave'
const view = ref<View>('status')

/** Shown in the "Klaar" column; older done cards fold away (they are archived a day after they were done). */
const DONE_SHOWN = 5

const emptyTexts: Record<TaskStatus, string> = {
  todo: 'Niets te doen.',
  doing: 'Nog niets bezig.',
  waiting: 'Niets in de wacht.',
  done: 'Nog niets afgerond.',
}

interface BoardColumn {
  id: string
  title: string
  section: TaskSection | null
  tasks: Task[]
  folded: Task[]
  foldedLabel: string
  count: string
  progress: number | null
  emptyText: string
  canAdd: boolean
  index: number
  /** Where a new or dropped card goes. */
  status: TaskStatus | null
  sectionId: string | null
}

/** The chip above the board (ADR 0057): the same filters as the Taken screen. */
const chip = ref<TaskChip>('all')

function factsOf(task: Task): ChipFacts {
  const card = task.report_id === null ? undefined : reports.value[task.report_id]
  return { done: task.done, waitingOnYou: card?.waiting_on === 'you', reported: card?.reported === true }
}

/** Whether a reporter filed the task: its column follows the conversation. */
function isReported(task: Task): boolean {
  return factsOf(task).reported
}

const visibleTasks = computed(() => (tasks.value ?? []).filter((task) => fitsChip(chip.value, factsOf(task))))
const chipCounts = computed(() => {
  const counts: Record<TaskChip, number> = { all: 0, waiting: 0, reported: 0, done: 0 }
  for (const task of tasks.value ?? []) {
    for (const key of Object.keys(counts) as TaskChip[]) if (fitsChip(key, factsOf(task))) counts[key]++
  }
  return counts
})

const columns = computed(() => columnsOf(visibleTasks.value, sections.value))
const names = computed(() => sectionNames(sections.value))

const boardColumns = computed<BoardColumn[]>(() => {
  if (view.value === 'status') {
    return statusColumnsOf(visibleTasks.value).map((column, index) => {
      const shown = column.status === 'done' ? column.tasks.slice(0, DONE_SHOWN) : column.tasks
      return {
        id: column.status,
        title: taskStatusLabels[column.status],
        section: null,
        tasks: shown,
        folded: column.tasks.slice(shown.length),
        foldedLabel: `${String(column.tasks.length - shown.length)} eerder afgerond`,
        count: String(column.tasks.length),
        progress: null,
        emptyText: emptyTexts[column.status],
        canAdd: column.status !== 'done',
        index,
        status: column.status,
        sectionId: null,
      }
    })
  }
  return columns.value.map((column, index) => {
    const total = column.open.length + column.done.length
    return {
      id: column.section?.id ?? 'los',
      title: column.section?.name ?? 'Zonder sectie',
      section: column.section,
      tasks: column.open,
      folded: column.done,
      foldedLabel: `${String(column.done.length)} afgerond`,
      count: `${String(column.done.length)}/${String(total)}`,
      progress: total === 0 ? 0 : Math.round((column.done.length / total) * 100),
      emptyText: total === 0 ? 'Nog geen taken.' : 'Alles afgerond.',
      canAdd: true,
      index: column.section ? sections.value.findIndex((s) => s.id === column.section?.id) : index,
      status: null,
      sectionId: column.section?.id ?? null,
    }
  })
})

/**
 * Column shown on a phone (< 720 px, ADR 0032): one column at a time, picked with a row of buttons above the board.
 * Starts at "Bezig" when something is in progress (otherwise "Te doen"), or at the first section; falls back to that
 * when the chosen column no longer exists (other view, section removed).
 */
const chosenColumn = ref<string | null>(null)
const shownColumn = computed(() => {
  const ids = boardColumns.value.map((column) => column.id)
  if (chosenColumn.value !== null && ids.includes(chosenColumn.value)) return chosenColumn.value
  if (view.value === 'status') return (tasks.value ?? []).some((t) => t.status === 'doing') ? 'doing' : 'todo'
  return ids[0] ?? null
})

/** The small heading on a card: its section in the status view, "Bezig" or "Wacht" in the section view. */
function kickerOf(task: Task): string | null {
  if (view.value === 'status') return task.section_id === null ? null : (names.value.get(task.section_id) ?? null)
  return task.status === 'doing' || task.status === 'waiting' ? taskStatusLabels[task.status] : null
}

function setView(next: View): void {
  view.value = next
  try {
    localStorage.setItem(VIEW_KEY, next)
  } catch {
    // No storage: the board opens per status next time.
  }
}
const doneCount = computed(() => (tasks.value ?? []).filter((t) => t.done).length)
const linked = computed(() => {
  const repo = props.project.github_repo
  return repo === null ? null : { ...props.project, github_repo: repo }
})

const dismissKey = computed(() => `taken-voorvoegsels-genegeerd:${projectId.value}`)
const prefixDismissed = ref(false)
const prefixCount = computed(() => (prefixDismissed.value ? 0 : prefixedCount(tasks.value ?? [])))
const conversionNote = ref<string | null>(null)

async function load(): Promise<void> {
  try {
    const list = await listTasks(projectId.value)
    tasks.value = list.tasks
    sections.value = list.sections
    reports.value = list.reports
    loadError.value = null
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(async () => {
  try {
    prefixDismissed.value = localStorage.getItem(dismissKey.value) === '1'
    if (localStorage.getItem(VIEW_KEY) === 'section') view.value = 'section'
  } catch {
    // No storage (private mode): the suggestion simply shows again.
  }
  await load()
})

// The opened report changed (answered, new status): its card follows, so reload the board.
watch(
  () => props.version,
  () => load(),
)

/** Runs one action and returns its API error, or null when it succeeded. */
async function run(action: () => Promise<void>, taskId: string | null = null): Promise<ApiError | null> {
  if (taskId !== null) busyIds.value.add(taskId)
  actionError.value = null
  try {
    await action()
    emit('changed')
    return null
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    return e
  } finally {
    if (taskId !== null) busyIds.value.delete(taskId)
  }
}

/** An action without a form: the error lands in one message above the board and the task list is reloaded. */
async function act(action: () => Promise<void>, taskId: string | null = null): Promise<void> {
  if (taskId !== null && busyIds.value.has(taskId)) return
  const error = await run(action, taskId)
  if (error === null) return
  actionError.value = error.userMessage
  await load()
}

function replaceTask(updated: Task): void {
  tasks.value = (tasks.value ?? []).map((t) => (t.id === updated.id ? updated : t))
}

async function onAdd(column: BoardColumn, title: string, settle: Settle): Promise<void> {
  const error = await run(async () => {
    await createTask(projectId.value, { title, sectionId: column.sectionId, status: column.status ?? undefined })
    // A task added to a section shifts positions after it; reload to keep one consistent order.
    await load()
  })
  settle(error?.userMessage ?? null)
}

/** Changes a task; the reload brings its report card along (status, who has to act). */
async function change(task: Task, update: Parameters<typeof updateTask>[2]): Promise<void> {
  replaceTask(await updateTask(projectId.value, task.id, update))
  await load()
}

function onToggle(task: Task): Promise<void> {
  return act(() => change(task, { done: !task.done }), task.id)
}

async function onSave(task: Task, wanted: TaskChange, settle: Settle): Promise<void> {
  const progress = { textSaved: false }
  const error = await run(async () => {
    const update: Parameters<typeof updateTask>[2] = {}
    if (wanted.title !== null) update.title = wanted.title
    if (wanted.description !== undefined) update.description = wanted.description
    if (wanted.status !== null) update.status = wanted.status
    if (Object.keys(update).length > 0) {
      await change(task, update)
      progress.textSaved = true
    }
    if (wanted.sectionId !== task.section_id) {
      await moveTask(projectId.value, task.id, wanted.sectionId)
      await load()
    }
  }, task.id)
  if (error !== null && (progress.textSaved || error.status === 404)) {
    // Only the section failed, or the task is gone: nothing typed is left to keep in the card.
    settle(null)
    actionError.value = error.userMessage
    await load()
    return
  }
  settle(error?.userMessage ?? null)
}

function onRemove(task: Task): Promise<void> {
  return act(async () => {
    await deleteTask(projectId.value, task.id)
    tasks.value = (tasks.value ?? []).filter((t) => t.id !== task.id)
  }, task.id)
}

function onArchive(task: Task): Promise<void> {
  return act(async () => {
    await archiveTask(projectId.value, task.id)
    tasks.value = (tasks.value ?? []).filter((t) => t.id !== task.id)
    archiveKey.value++
  }, task.id)
}

/** Shown below the board head; opening it loads the archive. A new key after each archiving reloads it. */
const archiveOpen = ref(false)
const archiveKey = ref(0)

function onArchiveDone(): Promise<void> {
  return act(async () => {
    const archived = await archiveDoneTasks(projectId.value)
    conversionNote.value = `${String(archived)} ${archived === 1 ? 'taak' : 'taken'} gearchiveerd.`
    tasks.value = (tasks.value ?? []).filter((t) => !t.done)
    archiveKey.value++
  })
}

async function onRestored(): Promise<void> {
  await load()
  emit('changed')
}

function onDragStart(task: Task, event: DragEvent): void {
  dragged.value = task
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', task.title)
  }
}

function onDrop(column: BoardColumn, beforeId: string | null): Promise<void> {
  const task = dragged.value
  dragged.value = null
  if (task === null || beforeId === task.id) return Promise.resolve()
  const status = column.status
  if (status !== null) {
    // Status view: dropping changes the status; the order within a status follows the list order.
    if (status === task.status) return Promise.resolve()
    // A closed issue stays done and an open one cannot be ticked off here: GitHub decides (same as the card's choices).
    if (task.github_issue_number !== null && (task.done || status === 'done')) return Promise.resolve()
    // A task a reporter filed follows its conversation (ADR 0033).
    if (isReported(task)) return Promise.resolve()
    return act(() => change(task, { status }), task.id)
  }
  const sectionId = column.sectionId
  return act(async () => {
    await moveTask(projectId.value, task.id, sectionId, beforeId)
    await load()
  }, task.id)
}

const addingSection = ref(false)
const sectionName = ref('')
const sectionField = ref<HTMLInputElement | null>(null)

async function openSection(): Promise<void> {
  addingSection.value = true
  await nextTick()
  sectionField.value?.focus()
}

function onAddSection(): Promise<void> {
  const name = sectionName.value.trim()
  if (name === '') return Promise.resolve()
  return act(async () => {
    const created = await createSection(projectId.value, name)
    sections.value = [...sections.value, created]
    // On a phone the new section is the column in view.
    chosenColumn.value = created.id
    sectionName.value = ''
    addingSection.value = false
    // A new section is a column of the section view only; show it.
    setView('section')
  })
}

async function onRename(section: TaskSection, name: string, settle: Settle): Promise<void> {
  const error = await run(async () => {
    const updated = await updateSection(projectId.value, section.id, { name })
    sections.value = sections.value.map((s) => (s.id === updated.id ? updated : s))
  })
  settle(error?.userMessage ?? null)
}

function onShift(section: TaskSection, position: number): Promise<void> {
  return act(async () => {
    await updateSection(projectId.value, section.id, { position })
    await load()
  })
}

function onRemoveSection(section: TaskSection): Promise<void> {
  return act(async () => {
    await deleteSection(projectId.value, section.id)
    await load()
  })
}

function onConvert(): Promise<void> {
  return act(async () => {
    const result = await sectionsFromPrefixes(projectId.value)
    conversionNote.value = `${String(result.tasks)} taken omgezet, ${String(result.sections)} nieuwe secties.`
    await load()
  })
}

function onDismiss(): void {
  prefixDismissed.value = true
  try {
    localStorage.setItem(dismissKey.value, '1')
  } catch {
    // See onMounted.
  }
}
</script>

<template>
  <section
    class="tasks-board"
    aria-labelledby="takenbord-titel"
  >
    <div class="board-head">
      <h2 id="takenbord-titel">
        Takenbord
      </h2>
      <span
        v-if="tasks && tasks.length > 0"
        class="hint"
      >{{ doneCount }}/{{ tasks.length }} afgerond</span>
      <div class="head-actions">
        <button
          v-if="!addingSection && !readonly"
          type="button"
          class="btn btn-secondary"
          @click="openSection"
        >
          + Sectie
        </button>
        <button
          v-if="!readonly && doneCount > 0"
          type="button"
          class="btn btn-secondary"
          @click="onArchiveDone"
        >
          Afgeronde archiveren
        </button>
        <button
          v-if="!readonly"
          type="button"
          class="btn btn-secondary"
          :aria-pressed="archiveOpen"
          @click="archiveOpen = !archiveOpen"
        >
          Archief
        </button>
      </div>
    </div>

    <div class="filters">
    <div
      class="views"
      role="group"
      aria-label="Weergave"
    >
      <button
        type="button"
        class="view-btn"
        :aria-pressed="view === 'status'"
        @click="setView('status')"
      >
        Per status
      </button>
      <button
        type="button"
        class="view-btn"
        :aria-pressed="view === 'section'"
        @click="setView('section')"
      >
        Per sectie
      </button>
    </div>

    <TaskChips
      v-model="chip"
      :counts="chipCounts"
      label="Welke taken op het bord"
    />
    </div>

    <form
      v-if="addingSection"
      class="new-section"
      novalidate
      @submit.prevent="onAddSection"
      @keydown.esc.prevent="addingSection = false"
    >
      <label
        for="sectie-nieuw"
        class="hint"
      >Nieuwe sectie</label>
      <input
        id="sectie-nieuw"
        ref="sectionField"
        v-model="sectionName"
        class="input"
        type="text"
        maxlength="100"
        autocomplete="off"
        placeholder="Bijvoorbeeld Woning"
      >
      <button
        type="submit"
        class="btn btn-primary"
        :disabled="sectionName.trim() === ''"
      >
        Toevoegen
      </button>
      <button
        type="button"
        class="btn btn-secondary"
        @click="addingSection = false"
      >
        Annuleren
      </button>
    </form>

    <TaskArchive
      v-if="archiveOpen && !readonly"
      :key="archiveKey"
      :project-id="project.id"
      @restored="onRestored"
    />

    <GithubSyncStatus
      v-if="linked"
      :project="linked"
      @synced="load().then(() => emit('changed'))"
    />

    <div
      v-if="prefixCount > 0 && !readonly"
      class="suggest"
    >
      <span>{{ prefixCount }} {{ prefixCount === 1 ? 'taak begint' : 'taken beginnen' }} met een voorvoegsel zoals "woning:". Omzetten naar secties?</span>
      <button
        type="button"
        class="btn btn-primary"
        @click="onConvert"
      >
        Omzetten
      </button>
      <button
        type="button"
        class="btn btn-secondary"
        @click="onDismiss"
      >
        Nee
      </button>
    </div>
    <p
      class="hint status"
      role="status"
    >
      {{ conversionNote ?? '' }}
    </p>

    <p
      v-if="actionError"
      class="form-error"
      role="alert"
    >
      {{ actionError }}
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
    <!-- A failed reload keeps the board: a card may hold text that is not saved yet. -->
    <template v-if="tasks !== null">
      <div
        class="column-picker"
        role="group"
        aria-label="Kolom tonen"
      >
        <button
          v-for="column in boardColumns"
          :key="`${view}-${column.id}`"
          type="button"
          class="pick"
          :aria-pressed="shownColumn === column.id"
          @click="chosenColumn = column.id"
        >
          {{ column.title }}
          <span class="pick-count">{{ column.count }}</span>
        </button>
      </div>
      <div class="columns">
        <TaskColumn
          v-for="column in boardColumns"
          :key="`${view}-${column.id}`"
          :class="{ shown: shownColumn === column.id }"
          :column-id="column.id"
          :title="column.title"
          :section="column.section"
          :tasks="column.tasks"
          :folded="column.folded"
          :folded-label="column.foldedLabel"
          :count="column.count"
          :progress="column.progress"
          :empty-text="column.emptyText"
          :kicker="kickerOf"
          :can-add="column.canAdd"
          :sections="sections"
          :index="column.index"
          :repo="project.github_repo"
          :reports="reports"
          :project-id="project.id"
          :busy-ids="busyIds"
          :dragging="dragged !== null"
          :readonly="readonly"
          @add="(title, settle) => onAdd(column, title, settle)"
          @toggle="onToggle"
          @save="onSave"
          @remove="onRemove"
          @archive="onArchive"
          @dragstart="onDragStart"
          @dragend="dragged = null"
          @drop="(beforeId) => onDrop(column, beforeId)"
          @rename="(name, settle) => column.section && onRename(column.section, name, settle)"
          @shift="(position) => column.section && onShift(column.section, position)"
          @remove-section="column.section && onRemoveSection(column.section)"
        />
      </div>
    </template>
    <p
      v-if="tasks?.some((t) => t.github_issue_number !== null)"
      class="hint"
    >
      Taken met een #nummer volgen GitHub: sluit of heropen het issue daar. Bezig, wacht en een sectie kiezen kan hier wel.
    </p>
    <p
      v-if="tasks?.some((t) => isReported(t))"
      class="hint"
    >
      Elke taak heeft een TAK-code en een gesprek: open het kaartje. Taken van een melder volgen hun gesprek: hun kolom wijzigt met de status.
    </p>
  </section>
</template>

<style scoped>
.tasks-board {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.board-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
}

h2 {
  margin: 0;
  font-size: var(--text-xl);
}

.head-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-left: auto;
}


.filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}

.views {
  display: inline-flex;
  align-self: flex-start;
  padding: 2px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.view-btn {
  min-height: var(--target-min);
  padding: 0 14px;
  border: 0;
  border-radius: calc(var(--radius-md) - 2px);
  background: none;
  color: var(--color-text-muted);
  font: inherit;
  font-size: var(--text-md);
  cursor: pointer;
}

.view-btn[aria-pressed='true'] {
  background: var(--color-fill);
  color: var(--color-fill-text);
  font-weight: 600;
}

.new-section {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.new-section .input {
  flex: 1 1 220px;
  min-width: 0;
}

.suggest {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  padding: 10px 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  font-size: var(--text-md);
}

.suggest span {
  flex: 1 1 260px;
}

/* The live region stays in the DOM (so screen readers know it) but takes no room while empty. */
.status:empty {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}

.columns {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 12px;
  align-items: start;
}

.column-picker {
  display: none;
}

/* Phone (ADR 0032): one column at a time, picked with a row of buttons (same pattern as the project board). */
@media (width < 720px) {
  .head-actions {
    gap: 6px;
    margin-left: 0;
  }

  .head-actions .btn {
    padding: 0 10px;
    font-size: var(--text-sm);
  }

  .column-picker {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    padding: 4px;
    border-radius: var(--radius-md);
    background: var(--color-column);
  }

  .pick {
    display: flex;
    flex: 1 1 72px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: var(--target-min);
    padding: 4px 6px;
    border: 0;
    border-radius: var(--radius-sm);
    background: none;
    color: var(--color-text-muted);
    font: inherit;
    font-size: var(--text-sm);
    line-height: 1.2;
    overflow-wrap: anywhere;
    cursor: pointer;
  }

  .pick[aria-pressed='true'] {
    background: var(--color-selected);
    color: var(--color-text);
    font-weight: 600;
  }

  .pick-count {
    font-variant-numeric: tabular-nums;
  }

  .columns {
    display: block;
  }

  .columns > :not(.shown) {
    display: none;
  }
}
</style>
