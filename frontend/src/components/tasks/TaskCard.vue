<script setup lang="ts">
import MarkdownText from '@/components/common/MarkdownText.vue'
import { computed, nextTick, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { waitingLabel } from '@/api/reports'
import { taskStatuses, taskStatusLabels, type ReportCard, type Task, type TaskSection, type TaskStatus } from '@/api/tasks'
import ReportStatusPill from '@/components/reports/ReportStatusPill.vue'

import type { Settle, TaskChange } from './task-board'

/**
 * One task as its own card on the board (ADR 0031): a small heading (the section in the status view, the status in
 * the section view), the title, an optional description and the issue link. Clicking the title opens editing in
 * place (title, description, status, section, delete after a confirmation); the selects are also the keyboard way to move a card.
 * GitHub issue tasks follow GitHub (ADR 0017): no title, description, done or delete here; their open column can
 * change. `readonly` (members, ADR 0026): no checkbox, no editing, no dragging.
 * Every task is a report too (ADR 0057): the card shows its code and status, and "Gesprek" (or the number of replies)
 * opens the conversation beside the board (also for members, who answer there). A task a reporter filed (ADR 0033) follows
 * that conversation: its title opens it, no checkbox and no editing; dragging only moves it between sections.
 * A builder can work on an ordinary task too (ADR 0037): its linked PR shows next to the title row.
 * A done card has "Archiveren" (ADR 0039): it leaves the board; the board's archive puts it back.
 */
const props = defineProps<{
  task: Task
  sections: readonly TaskSection[]
  /** The small heading above the title: a section name, a status label or nothing. */
  kicker: string | null
  repo: string | null
  /** Code, status and who has to act (every task has them, ADR 0057). */
  report?: ReportCard | null
  projectId: string
  busy: boolean
  readonly?: boolean
}>()
const emit = defineEmits<{
  toggle: []
  save: [change: TaskChange, settle: Settle]
  remove: []
  archive: []
  dragstart: [event: DragEvent]
  dragend: []
}>()

const fromGithub = computed(() => props.task.github_issue_number !== null)
/** A reporter filed it: the card opens the conversation and follows it. */
const fromReport = computed(() => props.report?.reported === true)
/** The conversation beside the board, for every task. */
const conversation = computed(() =>
  props.task.report_id === null ? null : { name: 'project-report' as const, params: { id: props.projectId, reportId: props.task.report_id } },
)
/** The title without the "TAK-0002 · " the code already shows above it. */
const reportTitle = computed(() => {
  const code = props.report?.code
  return code !== undefined && props.task.title.startsWith(`${code} · `) ? props.task.title.slice(code.length + 3) : props.task.title
})
const waiting = computed(() => (props.report ? waitingLabel(props.report) : null))
/** The PR link: its own URL, or the pull request in the project's repository. */
const prUrl = computed(() =>
  props.task.pr_url ?? (props.repo === null || props.task.pr_number === null ? null : `https://github.com/${props.repo}/pull/${String(props.task.pr_number)}`),
)
const commentCount = computed(() => props.task.comment_count)
/** Deleting takes the conversation and its images along. */
const deleteWarning = computed(() => {
  const replies = commentCount.value
  const talk = replies === 0 ? 'het gesprek' : `het gesprek (${String(replies)} ${replies === 1 ? 'reactie' : 'reacties'})`
  return `De taak, ${talk} en de afbeeldingen verdwijnen. Dit kun je niet ongedaan maken.`
})
const issueUrl = computed(() =>
  props.repo === null || props.task.github_issue_number === null
    ? null
    : `https://github.com/${props.repo}/issues/${String(props.task.github_issue_number)}`,
)
/** A closed issue stays done; an open one may move between the open columns only. */
const statusChoices = computed(() =>
  fromGithub.value ? (props.task.done ? [] : taskStatuses.filter((s) => s !== 'done')) : [...taskStatuses],
)

const editing = ref(false)
const saveError = ref<string | null>(null)
const confirmingDelete = ref(false)
const draftTitle = ref('')
const draftDescription = ref('')
const draftStatus = ref<TaskStatus>('todo')
const draftSection = ref<string>('')
const titleField = ref<HTMLInputElement | null>(null)
const statusField = ref<HTMLSelectElement | null>(null)
const sectionField = ref<HTMLSelectElement | null>(null)
const opener = ref<HTMLButtonElement | null>(null)

async function startEdit(): Promise<void> {
  draftTitle.value = props.task.title
  draftDescription.value = props.task.description ?? ''
  draftStatus.value = props.task.status
  draftSection.value = props.task.section_id ?? ''
  saveError.value = null
  confirmingDelete.value = false
  editing.value = true
  await nextTick()
  ;(fromGithub.value ? (statusField.value ?? sectionField.value) : titleField.value)?.focus()
}

async function stopEdit(): Promise<void> {
  editing.value = false
  await nextTick()
  opener.value?.focus()
}

function onSave(): void {
  const title = draftTitle.value.trim()
  if (!fromGithub.value && title === '') return
  const description = draftDescription.value.trim()
  saveError.value = null
  const change: TaskChange = {
    title: fromGithub.value || title === props.task.title ? null : title,
    description: fromGithub.value || description === (props.task.description ?? '') ? undefined : description === '' ? null : description,
    status: draftStatus.value === props.task.status ? null : draftStatus.value,
    sectionId: draftSection.value === '' ? null : draftSection.value,
  }
  emit('save', change, (error) => {
    saveError.value = error
    if (error === null && editing.value) void stopEdit()
  })
}
</script>

<template>
  <li
    class="task-card"
    :class="{ done: task.done, editing, lit: !editing && report?.waiting_on === 'you', [`status-${task.status}`]: true }"
    :draggable="!readonly && !editing && !busy"
    :data-report="report?.code"
    :data-task-id="task.id"
    @dragstart="emit('dragstart', $event)"
    @dragend="emit('dragend')"
  >
    <template v-if="editing">
      <form
        class="edit"
        novalidate
        @submit.prevent="onSave"
        @keydown.esc.prevent="stopEdit"
      >
        <template v-if="!fromGithub">
          <label class="field">
            <span class="label">Taak</span>
            <input
              ref="titleField"
              v-model="draftTitle"
              class="input"
              type="text"
              maxlength="500"
              autocomplete="off"
            >
          </label>
          <label class="field">
            <span class="label">Toelichting (optioneel)</span>
            <textarea
              v-model="draftDescription"
              class="input"
              rows="3"
              maxlength="10000"
            />
          </label>
        </template>
        <p
          v-else
          class="hint"
        >
          {{ task.title }} (titel en status open/gesloten volgen GitHub)
        </p>
        <div class="selects">
          <label
            v-if="statusChoices.length > 0"
            class="field"
          >
            <span class="label">Status</span>
            <select
              ref="statusField"
              v-model="draftStatus"
              class="input"
            >
              <option
                v-for="status in statusChoices"
                :key="status"
                :value="status"
              >{{ taskStatusLabels[status] }}</option>
            </select>
          </label>
          <label class="field">
            <span class="label">Sectie</span>
            <select
              ref="sectionField"
              v-model="draftSection"
              class="input"
            >
              <option value="">Zonder sectie</option>
              <option
                v-for="section in sections"
                :key="section.id"
                :value="section.id"
              >{{ section.name }}</option>
            </select>
          </label>
        </div>
        <p
          v-if="saveError"
          class="form-error"
          role="alert"
        >
          Opslaan mislukt: {{ saveError }}
        </p>
        <div class="actions">
          <button
            type="submit"
            class="btn btn-primary"
            :disabled="busy || (!fromGithub && draftTitle.trim() === '')"
          >
            Opslaan
          </button>
          <button
            type="button"
            class="btn btn-secondary"
            @click="stopEdit"
          >
            Annuleren
          </button>
          <button
            v-if="!fromGithub && !confirmingDelete"
            type="button"
            class="btn-link danger"
            :disabled="busy"
            @click="confirmingDelete = true"
          >
            Verwijderen
          </button>
        </div>
        <div
          v-if="confirmingDelete"
          class="confirm"
          role="group"
          aria-label="Verwijderen bevestigen"
        >
          <p class="hint">
            {{ deleteWarning }}
          </p>
          <div class="actions">
            <button
              type="button"
              class="btn btn-danger"
              :disabled="busy"
              @click="emit('remove')"
            >
              Definitief verwijderen
            </button>
            <button
              type="button"
              class="btn btn-secondary"
              @click="confirmingDelete = false"
            >
              Niet verwijderen
            </button>
          </div>
        </div>
      </form>
    </template>
    <template v-else-if="fromReport">
      <div class="top">
        <span class="code">{{ report?.code ?? 'Melding' }}</span>
        <ReportStatusPill
          v-if="report"
          class="report-status"
          :status="report.status"
          :approved="report.approved"
        />
      </div>
      <h4 class="title">
        <RouterLink
          v-if="conversation"
          :to="conversation"
          :aria-label="`Gesprek openen: ${task.title}`"
        >
          {{ reportTitle }}
        </RouterLink>
      </h4>
      <p
        v-if="waiting"
        class="waiting-on"
        :class="{ you: report?.waiting_on === 'you' }"
      >
        {{ waiting }}
      </p>
      <p
        v-if="kicker"
        class="report-kicker"
      >
        {{ kicker }}
      </p>
    </template>
    <template v-else>
      <div class="top">
        <span
          v-if="report"
          class="code"
        >{{ report.code }}</span>
        <ReportStatusPill
          v-if="report"
          class="report-status"
          :status="report.status"
          :approved="report.approved"
        />
        <span
          v-if="kicker"
          class="kicker"
        >{{ kicker }}</span>
        <a
          v-if="issueUrl"
          class="issue"
          :href="issueUrl"
          target="_blank"
          rel="noopener noreferrer"
          :aria-label="`GitHub-issue #${String(task.github_issue_number)} openen`"
        >#{{ task.github_issue_number }}</a>
        <span
          v-else-if="fromGithub"
          class="issue"
        >#{{ task.github_issue_number }}</span>
        <RouterLink
          v-if="conversation"
          class="meta conversation-link"
          :class="{ first: !fromGithub }"
          :to="conversation"
          :aria-label="`Gesprek openen: ${task.title}`"
        >{{ commentCount > 0 ? `${String(commentCount)} ${commentCount === 1 ? 'reactie' : 'reacties'}` : 'Gesprek' }}</RouterLink>
        <a
          v-if="prUrl"
          class="meta"
          :class="{ first: !fromGithub && conversation === null }"
          :href="prUrl"
          target="_blank"
          rel="noopener noreferrer"
          :aria-label="`PR #${String(task.pr_number)} openen op GitHub`"
        >PR #{{ task.pr_number }}</a>
        <span
          v-else-if="task.pr_number !== null"
          class="meta"
          :class="{ first: !fromGithub && conversation === null }"
        >PR #{{ task.pr_number }}</span>
      </div>
      <div class="main">
        <input
          v-if="!readonly"
          :id="`task-${task.id}`"
          type="checkbox"
          class="check"
          :checked="task.done"
          :disabled="busy || fromGithub"
          :aria-label="`Afgerond: ${task.title}`"
          @change="emit('toggle')"
        >
        <h4 class="title">
          <button
            v-if="!readonly"
            ref="opener"
            type="button"
            :aria-label="`Bewerken: ${task.title}`"
            @click="startEdit"
          >
            {{ task.title }}
          </button>
          <span v-else>{{ task.title }}</span>
        </h4>
      </div>
      <p
        v-if="waiting"
        class="waiting-on"
        :class="{ you: report?.waiting_on === 'you' }"
      >
        {{ waiting }}
      </p>
      <MarkdownText
        v-if="task.description"
        class="description"
        :text="task.description"
      />
    </template>
    <button
      v-if="task.done && !editing && !readonly"
      type="button"
      class="btn-link archive"
      :disabled="busy"
      :aria-label="`Archiveren: ${task.title}`"
      @click="emit('archive')"
    >
      Archiveren
    </button>
  </li>
</template>

<style scoped>
.archive {
  align-self: flex-end;
  font-size: var(--text-sm);
}

.task-card {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 10px 14px 12px;
  border-radius: var(--radius-sm);
  background: var(--color-raised);
}

.task-card.lit {
  background: var(--color-lit);
}

.task-card[draggable='true'] {
  cursor: grab;
}

.task-card.editing {
  padding: 10px;
}

.top {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 18px;
}

.top:empty {
  display: none;
}

.kicker {
  min-width: 0;
  overflow: hidden;
  font-size: var(--text-2xs);
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--color-text-muted);
}

.issue {
  display: inline-flex;
  align-items: center;
  min-width: 24px;
  min-height: 24px;
  margin-left: auto;
  font-size: var(--text-xs);
  font-weight: 600;
  color: var(--color-text-muted);
}

.meta {
  display: inline-flex;
  align-items: center;
  min-height: 24px;
  font-size: var(--text-xs);
  font-weight: 600;
  color: var(--color-text-muted);
  white-space: nowrap;
}

.meta.first {
  margin-left: auto;
}

a.meta {
  color: var(--color-accent);
}

.main {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}

.check {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 10px 0 0;
}

.title {
  flex: 1 1 auto;
  min-width: 0;
  margin: 0;
  font-size: var(--text-md);
  font-weight: 600;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.title > * {
  display: block;
  padding: 10px 0;
}

.title button {
  width: 100%;
  min-height: var(--target-min);
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: text;
}

.title a {
  display: flex;
  align-items: center;
  min-height: var(--target-min);
  color: inherit;
  text-decoration: none;
}

.title a:hover {
  text-decoration: underline;
}

.code {
  font-size: var(--text-xs);
  font-weight: 600;
  color: var(--color-text-muted);
}

.report-status {
  margin-left: auto;
}

.waiting-on {
  align-self: flex-start;
  margin: 0 0 2px;
  color: var(--color-accent);
  font-size: var(--text-sm);
  font-weight: 600;
}

.report-kicker {
  margin: 0;
  font-size: var(--text-xs);
  color: var(--color-text-muted);
}

.done .title {
  color: var(--color-text-muted);
  text-decoration: line-through;
}

.description {
  margin: 0;
  font-size: var(--text-sm);
  line-height: 1.4;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.edit {
  display: flex;
  flex-direction: column;
  gap: 10px;
  width: 100%;
}

.selects {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 10px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.label {
  font-size: var(--text-sm);
  color: var(--color-text-muted);
}

textarea.input {
  resize: vertical;
  min-height: 72px;
  font: inherit;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.confirm {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.danger {
  margin-left: auto;
  color: var(--color-danger);
}
</style>
