<script setup lang="ts">
import { computed, ref } from 'vue'

import { commentOnReport, type ReportDetail, type ReportPerson } from '@/api/reports'
import MentionField from '@/components/common/MentionField.vue'
import { useKeptText } from '@/composables/useKeptDraft'
import { useSubmit } from '@/composables/useSubmit'

/** Reply box under the conversation. A reply of the reporter on an open question answers it (back to akkoord). */
const props = defineProps<{ reportId: string; answersQuestion: boolean; people: readonly ReportPerson[] }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const body = ref('')
useKeptText(() => `reply:${props.reportId}`, body)
const canTag = computed(() => props.people.some((person) => !person.you))
const describedBy = computed(() => [canTag.value ? 'report-reply-tag' : '', props.answersQuestion ? 'report-reply-hint' : ''].filter((id) => id !== '').join(' ') || undefined)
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
    <MentionField
      id="report-reply"
      v-model="body"
      :people="props.people"
      rows="3"
      maxlength="10000"
      :aria-describedby="describedBy"
    />
    <p
      v-if="canTag"
      id="report-reply-tag"
      class="hint"
    >
      Typ @ om iemand te taggen; diegene krijgt een melding en een mail.
    </p>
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
