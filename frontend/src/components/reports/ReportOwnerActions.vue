<script setup lang="ts">
import { computed, ref } from 'vue'

import { setReportStatus, type ReportDetail } from '@/api/reports'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Owner only: put a report back on akkoord (a question nobody answers, a build that stalled, or reopening a closed
 * report), or reject it with a reason. Picking up, PR and done stay with the builder over MCP.
 */
const props = defineProps<{ report: ReportDetail }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const rejecting = ref(false)
const reason = ref('')
const { busy, error, fieldError, attempt } = useSubmit()

const canReopen = computed(() => props.report.status !== 'akkoord')
const canReject = computed(() => props.report.status !== 'klaar' && props.report.status !== 'afgewezen')

async function change(status: 'accepted' | 'rejected'): Promise<void> {
  const updated = await attempt(() => setReportStatus(props.report.id, status, status === 'rejected' ? reason.value.trim() : null))
  if (updated !== null) {
    rejecting.value = false
    reason.value = ''
    emit('changed', updated)
  }
}
</script>

<template>
  <section
    v-if="canReopen || canReject"
    class="owner"
    aria-labelledby="owner-heading"
  >
    <h3 id="owner-heading">
      Als eigenaar
    </h3>
    <div class="buttons">
      <button
        v-if="canReopen"
        type="button"
        class="btn btn-secondary"
        :disabled="busy"
        @click="change('accepted')"
      >
        {{ report.status === 'klaar' || report.status === 'afgewezen' ? 'Heropenen' : 'Terug naar akkoord' }}
      </button>
      <button
        v-if="canReject && !rejecting"
        type="button"
        class="btn btn-danger"
        :disabled="busy"
        @click="rejecting = true"
      >
        Afwijzen…
      </button>
    </div>
    <form
      v-if="rejecting"
      class="form"
      @submit.prevent="change('rejected')"
    >
      <label for="report-reason">Reden van afwijzen</label>
      <input
        id="report-reason"
        v-model="reason"
        class="input"
        maxlength="1000"
        required
      >
      <div class="buttons">
        <button
          type="submit"
          class="btn btn-danger"
          :disabled="busy || reason.trim() === ''"
        >
          Afwijzen
        </button>
        <button
          type="button"
          class="btn btn-secondary"
          @click="rejecting = false"
        >
          Annuleren
        </button>
      </div>
    </form>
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
.owner {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

h3 {
  margin: 0;
  font-size: var(--text-base);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
