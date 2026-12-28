<script setup lang="ts">
import MarkdownText from '@/components/common/MarkdownText.vue'
import MentionField from '@/components/common/MentionField.vue'
import { computed, ref } from 'vue'

import { authorNote, commentOnReport, type ReportDetail } from '@/api/reports'
import { useKeptText } from '@/composables/useKeptDraft'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'
import { session } from '@/session'

/**
 * The open question of a report, on top of the conversation (ADR 0033): to whom it is addressed, who asked it (and
 * whether through Claude), the question itself and, for the reporter, the answer box. Answering is a reply: the report
 * goes back to akkoord. Everyone else sees that it waits for the reporter; the owner also reads that their own reply
 * below answers a question a builder asked (ADR 0041).
 */
const props = defineProps<{ report: ReportDetail; hasOptions?: boolean }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const question = computed(() => props.report.open_question)
const reporterName = computed(() => props.report.reporter ?? 'de melder')
const heading = computed(() => (props.report.mine ? 'Open vraag aan jou' : `Open vraag aan ${reporterName.value}`))
const asker = computed(() => {
  const asked = question.value
  if (asked === null) return null
  const note = authorNote(asked.asked_by_role, asked.via)
  return `${asked.asked_by ?? 'Onbekend'}${note ? ` (${note})` : ''}`
})

/** The owner's reply in the box below ends the question too, when a builder asked it. */
const ownerAnswers = computed(() => session.user?.role === 'owner' && question.value?.owner_answers === true)

const answer = ref('')
useKeptText(() => `answer:${props.report.id}`, answer)
const { busy, error, fieldError, attempt } = useSubmit()

async function onSubmit(): Promise<void> {
  const text = answer.value.trim()
  if (text === '') return
  const updated = await attempt(() => commentOnReport(props.report.id, text))
  if (updated !== null) {
    answer.value = ''
    emit('changed', updated)
  }
}
</script>

<template>
  <section
    v-if="question"
    class="open-question"
    aria-labelledby="open-question-heading"
  >
    <h3 id="open-question-heading">
      {{ heading }}
    </h3>
    <p class="asked">
      Gesteld door {{ asker }} · <time :datetime="question.asked_at">{{ formatDateTime(question.asked_at) }}</time>
    </p>
    <MarkdownText
      v-if="question.body"
      class="question"
      :text="question.body"
    />
    <p
      v-else
      class="question"
    >
      Kies een van de opties hieronder.
    </p>
    <form
      v-if="report.mine"
      class="form answer"
      @submit.prevent="onSubmit"
    >
      <label for="open-question-answer">Je antwoord</label>
      <MentionField
        id="open-question-answer"
        v-model="answer"
        :people="report.people"
        rows="3"
        maxlength="10000"
        aria-describedby="open-question-answer-hint"
      />
      <p
        id="open-question-answer-hint"
        class="hint"
      >
        Na je antwoord gaat de melding terug naar akkoord en pakt de bouwer hem weer op.
      </p>
      <p
        v-if="fieldError('body') ?? error"
        class="form-error"
        role="alert"
      >
        {{ fieldError('body') ?? error }}
      </p>
      <div>
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="busy || answer.trim() === ''"
        >
          Antwoord versturen
        </button>
      </div>
    </form>
    <p
      v-else
      class="waiting"
    >
      Wacht op antwoord van {{ reporterName }}.
      <template v-if="ownerAnswers">
        Of beslis zelf: je reactie hieronder telt als antwoord en de bouwer pakt de melding weer op.
      </template>
    </p>
    <a
      v-if="!report.mine && ownerAnswers"
      href="#report-reply"
      class="btn btn-primary jump"
    >Antwoord geven</a>
  </section>
</template>

<style scoped>
.open-question {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px 16px;
  border: 1px solid var(--color-accent);
  border-left: 4px solid var(--color-accent);
  border-radius: var(--radius-sm);
  background: var(--color-raised);
}

h3 {
  margin: 0;
  font-size: var(--text-base);
  color: var(--tone-orange-text);
}

.asked {
  margin: 0;
  font-size: var(--text-sm);
  color: var(--tone-orange-text);
  overflow-wrap: anywhere;
}

.question {
  margin: 0;
  font-weight: 500;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.hint {
  margin: 0;
}

.jump {
  align-self: flex-start;
}

.answer {
  margin-top: 4px;
}

.waiting {
  margin: 0;
  font-size: var(--text-md);
  font-weight: 600;
  color: var(--tone-orange-text);
}
</style>
