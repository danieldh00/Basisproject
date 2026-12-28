<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { giveVerdict, withdrawApproval, type ReportDetail } from '@/api/reports'
import type { ApiClient } from '@/api/http'
import MarkdownText from '@/components/common/MarkdownText.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * A task to test (ADR 0074), on the desktop and in the app: what to check, the link, and for the reporter, a tester of the
 * project (ADR 0076) or the owner "Akkoord" and "Niet goed" (with a reason). Once approved it shows who and when, until the release.
 * An approval by Claude (ADR 0094) says so and shows its test report; the owner and testers can take any approval back.
 */
const props = defineProps<{ report: ReportDetail; client?: ApiClient; disabled?: boolean }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const approved = computed(() => props.report.approval?.state === 'approved')
const mayJudge = computed(() => props.report.may_judge)
const byClaude = computed(() => approved.value && props.report.approval?.approved_via === 'mcp')
const testReport = computed(() => {
  const id = byClaude.value ? props.report.approval?.test_report_comment_id : null
  return props.report.comments.find((comment) => comment.id === id)?.body ?? null
})
/** Only web links become clickable. */
const link = computed(() => {
  const url = props.report.test?.url ?? null
  return url !== null && url.startsWith('https://') ? url : null
})

const refusing = ref(false)
const reason = ref('')
const { busy, error, fieldError, attempt } = useSubmit()

// Two sources, not one list: a list is new on every refresh of the report, which would wipe a half typed reason.
watch(
  [() => props.report.id, () => props.report.test?.round],
  () => {
    refusing.value = false
    reason.value = ''
  },
)

async function send(verdict: 'approve' | 'reject'): Promise<void> {
  const round = props.report.test?.round
  if (round === undefined || props.disabled) return
  const text = verdict === 'reject' ? reason.value.trim() : null
  if (text === '') return
  const updated = await attempt(() => giveVerdict(props.report.id, round, verdict, text, props.client))
  if (updated !== null) {
    refusing.value = false
    reason.value = ''
    emit('changed', updated)
  }
}

async function withdraw(): Promise<void> {
  if (props.disabled) return
  const updated = await attempt(() => withdrawApproval(props.report.id, props.client))
  if (updated !== null) emit('changed', updated)
}
</script>

<template>
  <section
    v-if="report.status === 'te testen' && report.test"
    class="testing"
    aria-labelledby="testing-heading"
  >
    <h3 id="testing-heading">
      {{ approved ? 'Goedgekeurd · wacht op release' : 'Te testen' }}
    </h3>
    <p
      v-if="approved"
      class="approved"
    >
      {{ byClaude ? 'Goedgekeurd door Claude namens' : 'Akkoord van' }} {{ report.approval?.approved_by ?? 'onbekend' }}<template v-if="report.approval?.approved_at">
        · <time :datetime="report.approval.approved_at">{{ formatDateTime(report.approval.approved_at) }}</time>
      </template>
    </p>
    <details
      v-if="testReport"
      class="test-report"
      open
    >
      <summary>Testverslag</summary>
      <MarkdownText :text="testReport" />
    </details>
    <p class="instructions">
      {{ report.test.instructions }}
    </p>
    <p
      v-if="link"
      class="link"
    >
      <a
        :href="link"
        target="_blank"
        rel="noopener noreferrer"
      >Testpagina openen</a>
    </p>
    <template v-if="mayJudge">
      <div
        v-if="!refusing"
        class="buttons"
      >
        <button
          v-if="!approved"
          type="button"
          class="btn btn-primary primary"
          :disabled="busy || disabled"
          @click="send('approve')"
        >
          Akkoord
        </button>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="busy || disabled"
          @click="refusing = true"
        >
          {{ approved ? 'Toch niet goed' : 'Niet goed' }}
        </button>
        <button
          v-if="report.may_withdraw"
          type="button"
          class="btn btn-secondary"
          :disabled="busy || disabled"
          @click="withdraw"
        >
          Akkoord intrekken
        </button>
      </div>
      <form
        v-else
        class="form"
        @submit.prevent="send('reject')"
      >
        <label for="testing-reason">Wat is er niet goed?</label>
        <textarea
          id="testing-reason"
          v-model="reason"
          class="input"
          rows="3"
          maxlength="9000"
          required
        />
        <div class="buttons">
          <button
            type="submit"
            class="btn btn-danger"
            :disabled="busy || disabled || reason.trim() === ''"
          >
            Versturen
          </button>
          <button
            type="button"
            class="btn btn-secondary"
            @click="refusing = false"
          >
            Annuleren
          </button>
        </div>
      </form>
    </template>
    <p
      v-else-if="!approved"
      class="approved"
    >
      Wacht op akkoord van {{ report.reporter ?? 'de melder' }}.
    </p>
    <p
      v-if="fieldError('reason') ?? error"
      class="form-error"
      role="alert"
    >
      {{ fieldError('reason') ?? error }}
    </p>
  </section>
</template>

<style scoped>
.testing {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px 16px;
  border: 1px solid var(--tone-yellow-text);
  border-left: 4px solid var(--tone-yellow-text);
  border-radius: var(--radius-sm);
  background: var(--color-raised);
}

h3 {
  color: var(--tone-yellow-text);
  margin: 0;
  font-size: var(--text-base);
}

p {
  margin: 0;
  overflow-wrap: anywhere;
}

.instructions {
  white-space: pre-wrap;
}

.approved {
  font-size: var(--text-md);
  font-weight: 600;
}

.test-report {
  padding: 4px 12px;
  border: 1px solid var(--tone-yellow-text);
  border-radius: var(--radius-xs);
  background: var(--color-surface);
  color: var(--color-text);
  overflow-wrap: anywhere;
}

.test-report summary {
  min-height: var(--target-min);
  align-content: center;
  font-weight: 600;
  cursor: pointer;
}

.link a {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

textarea.input {
  padding: 10px 12px;
  resize: vertical;
  background: var(--color-surface);
}
</style>
