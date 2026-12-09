<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { chooseOption, fetchReport, type ReportAttachment, type ReportDetail } from '@/api/reports'
import { useSubmit } from '@/composables/useSubmit'
import { session } from '@/session'

import ReportComposer from './ReportComposer.vue'
import ReportFacts from './ReportFacts.vue'
import ReportOptions from './ReportOptions.vue'
import ReportOwnerActions from './ReportOwnerActions.vue'
import ReportTimeline from './ReportTimeline.vue'

/**
 * One report with its conversation (design "Meldingen C", right side): the report, its screenshots, the options to
 * choose from, the conversation and a reply box. Routed (`/meldingen/:id`), so it can be linked.
 */
const props = defineProps<{ id: string }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const report = ref<ReportDetail | null>(null)
const loadError = ref<string | null>(null)
const heading = ref<HTMLElement | null>(null)
const choosing = useSubmit()

const isOwner = computed(() => session.user?.role === 'owner')
const options = computed(() => report.value?.attachments.filter((attachment) => attachment.kind === 'option') ?? [])
const questionOpen = computed(() => report.value?.status === 'vraag open')
const canChoose = computed(() => questionOpen.value && (report.value?.mine === true || isOwner.value))

async function load(): Promise<void> {
  const id = props.id
  report.value = null
  loadError.value = null
  try {
    const fetched = await fetchReport(id)
    // Another report may have been opened meanwhile; a late answer must not land on it.
    if (props.id === id) report.value = fetched
  } catch (e) {
    if (props.id === id) loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
  await nextTick()
  heading.value?.focus()
}

watch(() => props.id, load, { immediate: true })

function onChanged(updated: ReportDetail): void {
  report.value = updated
  emit('changed', updated)
}

async function onChoose(option: ReportAttachment): Promise<void> {
  const updated = await choosing.attempt(() => chooseOption(props.id, option.id))
  if (updated !== null) onChanged(updated)
}
</script>

<template>
  <article
    class="card conversation"
    aria-labelledby="report-heading"
  >
    <div class="head">
      <h2
        id="report-heading"
        ref="heading"
        tabindex="-1"
      >
        <span class="code">{{ report?.code ?? 'Melding' }}</span> {{ report?.title }}
      </h2>
      <RouterLink
        :to="{ name: 'reports' }"
        class="close"
        aria-label="Melding sluiten"
      >
        ✕
      </RouterLink>
    </div>
    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Melding laden mislukt: {{ loadError }}
    </p>
    <p
      v-else-if="report === null"
      class="hint"
    >
      Melding laden…
    </p>
    <template v-else>
      <p
        v-if="canChoose && options.length > 0"
        class="ask"
        role="status"
      >
        Er wacht een keuze op je: kies een optie hieronder, of reageer als geen ervan past.
      </p>
      <ReportFacts :report="report" />
      <ReportOptions
        v-if="options.length > 0"
        :report-id="report.id"
        :options="options"
        :can-choose="canChoose"
        :busy="choosing.busy.value"
        @choose="onChoose"
      />
      <p
        v-if="choosing.error.value"
        class="form-error"
        role="alert"
      >
        Kiezen mislukt: {{ choosing.error.value }}
      </p>
      <ReportTimeline :comments="report.comments" />
      <ReportComposer
        :report-id="report.id"
        :answers-question="questionOpen && report.mine"
        @changed="onChanged"
      />
      <ReportOwnerActions
        v-if="isOwner"
        :report="report"
        @changed="onChanged"
      />
    </template>
  </article>
</template>

<style scoped>
.conversation {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
  min-width: 0;
}

.head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: 1.125rem;
  overflow-wrap: anywhere;
}

/* Focus is moved here by script for screen readers; the heading is no control, so no focus ring. */
h2:focus {
  outline: none;
}

.code {
  color: var(--color-text-muted);
  font-weight: 600;
}

.close {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
  text-decoration: none;
}

.ask {
  margin: 0;
  padding: 10px 14px;
  border-radius: 10px;
  background: #fff7ed;
  color: #9a3412;
  font-weight: 500;
}

</style>
