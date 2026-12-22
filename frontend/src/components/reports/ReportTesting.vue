<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { giveVerdict, type ReportDetail } from '@/api/reports'
import type { ApiClient } from '@/api/http'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'
import { session } from '@/session'

/**
 * A task to test (ADR 0074), on the desktop and in the app: what to check, the link, and for the reporter or the owner
 * "Akkoord" and "Niet goed" (with a reason). Once approved it shows who and when, until the release.
 */
const props = defineProps<{ report: ReportDetail; client?: ApiClient; disabled?: boolean }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const approved = computed(() => props.report.approval?.state === 'approved')
const mayJudge = computed(() => props.report.mine || session.user?.role === 'owner')
/** Only web links become clickable. */
const link = computed(() => {
  const url = props.report.test?.url ?? null
  return url !== null && url.startsWith('https://') ? url : null
})

const refusing = ref(false)
const reason = ref('')
const { busy, error, fieldError, attempt } = useSubmit()

watch(
  () => [props.report.id, props.report.test?.round],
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
      Akkoord van {{ report.approval?.approved_by ?? 'onbekend' }}<template v-if="report.approval?.approved_at">
        · <time :datetime="report.approval.approved_at">{{ formatDateTime(report.approval.approved_at) }}</time>
      </template>
    </p>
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
  border: 1px solid #fde047;
  border-left: 4px solid #ca8a04;
  border-radius: 10px;
  background: #fefce8;
  color: #422006;
}

h3 {
  margin: 0;
  font-size: 1rem;
}

p {
  margin: 0;
  overflow-wrap: anywhere;
}

.instructions {
  white-space: pre-wrap;
}

.approved {
  font-size: 0.875rem;
  font-weight: 600;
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
