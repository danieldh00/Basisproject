<script setup lang="ts">
import { ref } from 'vue'

import { commentOnReport, type ReportDetail } from '@/api/reports'
import { useSubmit } from '@/composables/useSubmit'

/** Reply box under the conversation. A reply of the reporter on an open question answers it (back to akkoord). */
const props = defineProps<{ reportId: string; answersQuestion: boolean }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const body = ref('')
const { busy, error, fieldError, attempt } = useSubmit()

async function onSubmit(): Promise<void> {
  const text = body.value.trim()
  if (text === '') return
  const updated = await attempt(() => commentOnReport(props.reportId, text))
  if (updated !== null) {
    body.value = ''
    emit('changed', updated)
  }
}
</script>

<template>
  <form
    class="form composer"
    @submit.prevent="onSubmit"
  >
    <label for="report-reply">Reageren</label>
    <textarea
      id="report-reply"
      v-model="body"
      class="input"
      rows="3"
      maxlength="10000"
      :aria-describedby="props.answersQuestion ? 'report-reply-hint' : undefined"
    />
    <p
      v-if="props.answersQuestion"
      id="report-reply-hint"
      class="hint"
    >
      Je reactie beantwoordt de open vraag; de melding gaat dan terug naar akkoord.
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
        :disabled="busy || body.trim() === ''"
      >
        Versturen
      </button>
    </div>
  </form>
</template>

<style scoped>
textarea.input {
  padding: 10px 12px;
  resize: vertical;
}
</style>
