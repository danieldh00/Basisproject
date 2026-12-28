<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'

import type { ReportCard, Task, TaskSection } from '@/api/tasks'

import TaskCard from './TaskCard.vue'
import type { Settle, TaskChange } from './task-board'

/**
 * One column of the task board (ADR 0031): a status (Te doen, Bezig, Wacht, Klaar) or a section, with its cards,
 * older cards folded away, and an inline "Taak toevoegen". In the section view the name is a button to rename the
 * section, move it left or right or remove it, and a bar shows its progress. Drag and drop: dropping on a card
 * reports that card, dropping elsewhere reports the end of the column.
 */
const props = defineProps<{
  columnId: string
  title: string
  /** Set in the section view for a real section: renaming and moving it. */
  section: TaskSection | null
  tasks: readonly Task[]
  folded: readonly Task[]
  foldedLabel: string
  count: string
  /** Percentage done, or null for no bar (status view). */
  progress: number | null
  emptyText: string
  kicker: (task: Task) => string | null
  canAdd: boolean
  sections: readonly TaskSection[]
  index: number
  repo: string | null
  /** Card details of reports (ADR 0033), by report id. */
  reports: Readonly<Record<string, ReportCard>>
  projectId: string
  busyIds: ReadonlySet<string>
  dragging: boolean
  readonly?: boolean
}>()
const emit = defineEmits<{
  add: [title: string, settle: Settle]
  toggle: [task: Task]
  save: [task: Task, change: TaskChange, settle: Settle]
  remove: [task: Task]
  archive: [task: Task]
  dragstart: [task: Task, event: DragEvent]
  dragend: []
  drop: [beforeId: string | null]
  rename: [name: string, settle: Settle]
  shift: [position: number]
  removeSection: []
}>()

const headingId = computed(() => `kolom-${props.columnId}`)

const adding = ref(false)
const newTitle = ref('')
const sending = ref(false)
const addError = ref<string | null>(null)
const addField = ref<HTMLInputElement | null>(null)

async function openAdd(): Promise<void> {
  adding.value = true
  await nextTick()
  addField.value?.focus()
}

function onAdd(): void {
  const title = newTitle.value.trim()
  if (title === '' || sending.value) return
  sending.value = true
  addError.value = null
  emit('add', title, (error) => {
    sending.value = false
    addError.value = error
    if (error === null) newTitle.value = ''
  })
}

const renaming = ref(false)
const draftName = ref('')
const renameError = ref<string | null>(null)
const nameField = ref<HTMLInputElement | null>(null)

async function openRename(): Promise<void> {
  if (props.section === null) return
  draftName.value = props.section.name
  renameError.value = null
  renaming.value = true
  await nextTick()
  nameField.value?.focus()
}

function onRename(): void {
  const next = draftName.value.trim()
  if (next === '' || next === props.section?.name) {
    renaming.value = false
    return
  }
  emit('rename', next, (error) => {
    renameError.value = error
    if (error === null) renaming.value = false
  })
}

const over = ref(false)

/** Drop target: the card under the pointer, or the end of the column. */
function onDrop(event: DragEvent): void {
  over.value = false
  if (props.readonly) return
  const card = (event.target as HTMLElement | null)?.closest<HTMLElement>('[data-task-id]')
  emit('drop', card?.dataset.taskId ?? null)
}
</script>

<template>
  <section
    class="column"
    :class="{ over: over && dragging }"
    :aria-labelledby="headingId"
    @dragover.prevent="over = true"
    @dragleave="over = false"
    @drop.prevent="onDrop"
  >
    <form
      v-if="renaming"
      class="rename"
      novalidate
      @submit.prevent="onRename"
      @keydown.esc.prevent="renaming = false"
    >
      <label
        :id="headingId"
        class="label"
        :for="`${headingId}-naam`"
      >Naam van de sectie</label>
      <input
        :id="`${headingId}-naam`"
        ref="nameField"
        v-model="draftName"
        class="input"
        type="text"
        maxlength="100"
        autocomplete="off"
      >
      <div class="row">
        <button
          type="submit"
          class="btn btn-primary"
        >
          Opslaan
        </button>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="index === 0"
          aria-label="Sectie naar links"
          @click="emit('shift', index - 1)"
        >
          ←
        </button>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="index >= sections.length - 1"
          aria-label="Sectie naar rechts"
          @click="emit('shift', index + 1)"
        >
          →
        </button>
        <button
          type="button"
          class="btn-link danger"
          @click="emit('removeSection')"
        >
          Sectie verwijderen
        </button>
      </div>
      <p
        v-if="renameError"
        class="form-error"
        role="alert"
      >
        Hernoemen mislukt: {{ renameError }}
      </p>
      <p class="hint">
        Verwijderen houdt de taken; ze komen bij "Zonder sectie".
      </p>
    </form>
    <h3
      v-else
      :id="headingId"
      class="column-title"
    >
      <button
        v-if="section && !readonly"
        type="button"
        class="name"
        :aria-label="`Sectie ${title} wijzigen`"
        @click="openRename"
      >
        {{ title }}
      </button>
      <span
        v-else
        class="name"
      >{{ title }}</span>
      <span class="count">{{ count }}</span>
    </h3>
    <div
      v-if="progress !== null"
      class="progress"
      role="presentation"
    >
      <i :style="{ width: `${String(progress)}%` }" />
    </div>

    <ul class="cards">
      <TaskCard
        v-for="task in tasks"
        :key="task.id"
        :task="task"
        :sections="sections"
        :kicker="kicker(task)"
        :repo="repo"
        :report="task.report_id === null ? null : (reports[task.report_id] ?? null)"
        :project-id="projectId"
        :busy="busyIds.has(task.id)"
        :readonly="readonly"
        @toggle="emit('toggle', task)"
        @save="(change, settle) => emit('save', task, change, settle)"
        @remove="emit('remove', task)"
        @archive="emit('archive', task)"
        @dragstart="(event) => emit('dragstart', task, event)"
        @dragend="emit('dragend')"
      />
    </ul>
    <p
      v-if="tasks.length === 0"
      class="empty"
    >
      {{ emptyText }}
    </p>

    <details
      v-if="folded.length > 0"
      class="done"
    >
      <summary>{{ foldedLabel }}</summary>
      <ul class="cards">
        <TaskCard
          v-for="task in folded"
            :key="task.id"
          :task="task"
          :sections="sections"
          :kicker="kicker(task)"
          :repo="repo"
          :report="task.report_id === null ? null : (reports[task.report_id] ?? null)"
          :project-id="projectId"
          :busy="busyIds.has(task.id)"
          :readonly="readonly"
          @toggle="emit('toggle', task)"
          @save="(change, settle) => emit('save', task, change, settle)"
          @remove="emit('remove', task)"
          @archive="emit('archive', task)"
          @dragstart="(event) => emit('dragstart', task, event)"
          @dragend="emit('dragend')"
        />
      </ul>
    </details>

    <form
      v-if="canAdd && adding"
      class="add"
      novalidate
      @submit.prevent="onAdd"
      @keydown.esc.prevent="adding = false"
    >
      <input
        ref="addField"
        v-model="newTitle"
        class="input"
        type="text"
        maxlength="500"
        autocomplete="off"
        :aria-label="`Nieuwe taak in ${title}`"
        placeholder="Nieuwe taak"
      >
      <button
        type="submit"
        class="btn btn-secondary"
        :disabled="sending || newTitle.trim() === ''"
      >
        Toevoegen
      </button>
      <p
        v-if="addError"
        class="form-error"
        role="alert"
      >
        Toevoegen mislukt: {{ addError }}
      </p>
    </form>
    <button
      v-else-if="canAdd"
      type="button"
      class="btn-link add-open"
      @click="openAdd"
    >
      + Taak toevoegen
    </button>
  </section>
</template>

<style scoped>
.column {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 2px solid transparent;
  border-radius: var(--radius-lg);
  background: var(--color-surface);
}

.column.over {
  border-color: var(--color-accent);
}

.column-title {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--text-md);
  font-weight: 600;
}

.name {
  min-height: var(--target-min);
  padding: 0 4px;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  overflow-wrap: anywhere;
}

span.name {
  display: inline-flex;
  align-items: center;
}

button.name {
  cursor: pointer;
}

.count {
  flex: none;
  color: var(--color-text-muted);
  font-weight: 500;
  font-size: var(--text-md);
}

.progress {
  height: 4px;
  margin: 0 4px 4px;
  border-radius: 2px;
  background: var(--color-border-strong);
  overflow: hidden;
}

.progress i {
  display: block;
  height: 100%;
  background: var(--color-accent);
}

.cards {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.empty {
  margin: 0;
  padding: 0 4px;
  color: var(--color-text-muted);
  font-size: var(--text-md);
}

.done summary {
  display: flex;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 4px;
  color: var(--color-text-muted);
  font-size: var(--text-md);
  cursor: pointer;
}

.done .cards {
  margin-top: 4px;
}

.add {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.add .input {
  flex: 1 1 120px;
  min-width: 0;
}

.add .form-error {
  flex-basis: 100%;
}

.add-open {
  align-self: flex-start;
  padding: 0 4px;
  font-size: var(--text-md);
  color: var(--color-text-muted);
  text-decoration: none;
  font-weight: 600;
}

.rename {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.rename .row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.label {
  font-size: var(--text-sm);
  color: var(--color-text-muted);
}

.danger {
  color: var(--color-danger);
}
</style>
