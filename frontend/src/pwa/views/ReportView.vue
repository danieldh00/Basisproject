<script setup lang="ts">
import { ref } from 'vue'

import { attachmentUrl, authorNote, commentOnReport, fetchReport, statusLabel } from '@/api/reports'
import MentionField from '@/components/common/MentionField.vue'
import TaggedText from '@/components/common/TaggedText.vue'
import ReportTesting from '@/components/reports/ReportTesting.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

import ClampText from '../components/ClampText.vue'
import { clientFor } from '../client'
import { useLive } from '../live'
import { offline, useDirty } from '../state'

/**
 * Melding (ADR 0053): the report, an open question highlighted, the conversation, and a reply bar above the tab bar.
 * Choosing an option or changing the status stays on the desktop.
 */
const props = defineProps<{ id: string }>()
const client = clientFor('reports')
const report = useLive(() => fetchReport(props.id, client), 30_000)
const { busy, error, run } = useSubmit()

const reply = ref('')
useDirty(() => reply.value.trim() !== '')

async function send(): Promise<void> {
  const body = reply.value.trim()
  if (body === '' || offline.value) return
  const ok = await run(() => commentOnReport(props.id, body, client))
  if (!ok) return
  reply.value = ''
  await report.reload()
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
          {{ report.data.value.code }} · {{ statusLabel(report.data.value.status, report.data.value.approval?.state === 'approved') }}
        </p>
        <h1>{{ report.data.value.title }}</h1>
      </div>
      <ReportTesting
        :report="report.data.value"
        :client="client"
        :disabled="offline"
        @changed="report.reload()"
      />
      <ClampText
        class="bubble"
        :lines="8"
      >
        {{ report.data.value.body }}
      </ClampText>
      <section
        v-if="report.data.value.open_question"
        class="bubble question"
      >
        <span class="who">Open vraag van {{ report.data.value.open_question.asked_by ?? 'Claude' }}</span>
        <ClampText :lines="8">
          {{ report.data.value.open_question.body ?? 'Kies een optie op de computer.' }}
        </ClampText>
      </section>
      <img
        v-for="attachment in report.data.value.attachments"
        :key="attachment.id"
        class="shot"
        :src="attachmentUrl(report.data.value.id, attachment.id)"
        :alt="attachment.title ?? attachment.label ?? 'Bijlage'"
        :width="attachment.width"
        :height="attachment.height"
        loading="lazy"
      >
      <ul class="list">
        <li
          v-for="comment in report.data.value.comments"
          :key="comment.id"
          class="bubble"
        >
          <span class="who">{{ comment.author ?? 'Onbekend' }}<template v-if="authorNote(comment.author_role, comment.via)"> · {{ authorNote(comment.author_role, comment.via) }}</template> · {{ formatDateTime(comment.created_at) }}</span>
          <ClampText :lines="8">
            <TaggedText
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
.shot {
  max-width: 100%;
  height: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
}
</style>
