<script setup lang="ts">
import { computed, ref } from 'vue'

import { attachmentUrl, authorNote, commentOnReport, fetchReport } from '@/api/reports'
import MarkdownText from '@/components/common/MarkdownText.vue'
import MentionField from '@/components/common/MentionField.vue'
import ImageLightbox from '@/components/reports/ImageLightbox.vue'
import ReportFacts from '@/components/reports/ReportFacts.vue'
import ReportTesting from '@/components/reports/ReportTesting.vue'
import { useKeptText } from '@/composables/useKeptDraft'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'
import { session } from '@/session'

import ClampText from '../components/ClampText.vue'
import TaskStatusPicker from '../components/TaskStatusPicker.vue'
import { clientFor } from '../client'
import { reloadAll, useLive } from '../live'
import { hasPart, offline, useDirty } from '../state'

/**
 * Taak (ADR 0053): where a tap on a task lands, from every list, a push or the board. The same facts as on the desktop, an open
 * question highlighted, the conversation, and a reply bar above the tab bar. The owner can move the task to another column.
 * Choosing an option stays on the desktop.
 */
const props = defineProps<{ id: string }>()
const client = clientFor('reports')
const report = useLive(() => fetchReport(props.id, client), 30_000)
const { busy, error, run } = useSubmit()

const canMove = computed(() => session.user?.role === 'owner' && hasPart('projects'))
const options = computed(() => report.data.value?.attachments.filter((attachment) => attachment.kind === 'option') ?? [])

const reply = ref('')
useKeptText(() => `reply:${props.id}`, reply)
useDirty(() => reply.value.trim() !== '')

async function send(): Promise<void> {
  const body = reply.value.trim()
  if (body === '' || offline.value) return
  const ok = await run(() => commentOnReport(props.id, body, client))
  if (!ok) return
  reply.value = ''
  await reloadAll()
}
</script>

<template>
  <main class="page with-actionbar">
    <p
      v-if="report.error.value && report.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ report.error.value }}
    </p>
    <template v-if="report.data.value">
      <div>
        <p class="hint">
          {{ report.data.value.code }}
        </p>
        <h1>{{ report.data.value.title }}</h1>
      </div>
      <TaskStatusPicker
        v-if="canMove && report.data.value.task_id"
        :project-id="report.data.value.project_id"
        :task-id="report.data.value.task_id"
        :report-status="report.data.value.status"
        @changed="reloadAll()"
      />
      <ReportFacts
        class="facts copyable"
        :report="report.data.value"
      />
      <ReportTesting
        :report="report.data.value"
        :client="client"
        :disabled="offline"
        @changed="reloadAll()"
      />
      <section
        v-if="report.data.value.open_question"
        class="bubble question"
      >
        <span class="who">Open vraag van {{ report.data.value.open_question.asked_by ?? 'Claude' }}</span>
        <ClampText :lines="8">
          <MarkdownText :text="report.data.value.open_question.body ?? 'Kies een optie op de computer.'" />
        </ClampText>
      </section>
      <ul
        v-if="options.length > 0"
        class="options"
        aria-label="Opties"
      >
        <li
          v-for="option in options"
          :key="option.id"
        >
          <ImageLightbox
            :src="attachmentUrl(report.data.value.id, option.id)"
            :alt="[option.label, option.title].filter((part) => part !== null).join(' · ') || 'Optie'"
            :width="option.width"
            :height="option.height"
          />
          <span class="hint">{{ [option.label, option.title].filter((part) => part !== null).join(' · ') }}</span>
        </li>
      </ul>
      <ul class="list">
        <li
          v-for="comment in report.data.value.comments"
          :key="comment.id"
          class="bubble"
        >
          <span class="who">{{ comment.author ?? 'Onbekend' }}<template v-if="authorNote(comment.author_role, comment.via)"> · {{ authorNote(comment.author_role, comment.via) }}</template> · {{ formatDateTime(comment.created_at) }}</span>
          <ClampText :lines="8">
            <MarkdownText
              :text="comment.body"
              :tags="comment.mentions"
            />
          </ClampText>
        </li>
      </ul>
    </template>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <form
      class="actionbar"
      @submit.prevent="send"
    >
      <MentionField
        v-model="reply"
        single
        :people="report.data.value?.people ?? []"
        placeholder="Antwoord"
        aria-label="Antwoord"
        enterkeyhint="send"
      />
      <button
        type="submit"
        class="btn primary"
        :disabled="busy || offline || reply.trim() === ''"
      >
        Stuur
      </button>
    </form>
  </main>
</template>

<style scoped>
/* Screenshots as small pictures (a tap opens them full size), so the conversation stays in view. */
.facts :deep(.shots) {
  grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
}

.facts :deep(.thumb img) {
  height: 96px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  object-fit: cover;
}

.facts :deep(summary)::after {
  margin-left: 6px;
  color: var(--color-text-muted);
  content: '▾';
}

.options {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
