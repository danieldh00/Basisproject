<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'

import { ApiError } from '@/api/errors'
import { chooseOption, fetchReport, type ReportAttachment, type ReportDetail } from '@/api/reports'
import { useSubmit } from '@/composables/useSubmit'
import { session } from '@/session'

import ReportComposer from './ReportComposer.vue'
import ReportFacts from './ReportFacts.vue'
import ReportOpenQuestion from './ReportOpenQuestion.vue'
import ReportOptions from './ReportOptions.vue'
import ReportOwnerActions from './ReportOwnerActions.vue'
import ReportScreenshotAdd from './ReportScreenshotAdd.vue'
import ReportTesting from './ReportTesting.vue'
import ReportTimeline from './ReportTimeline.vue'
import { MAX_SCREENSHOTS } from './screenshots'

/**
 * One task with its conversation (design "Meldingen C", right side; every task is a report, ADR 0057): an open question on top (ADR 0033) with the options to
 * choose from right below it, the report, its screenshots, the conversation and a reply box. Routed, so it can be linked: as the
 * opened card on a project's board (`/projecten/:id/melding/:reportId`) or in the Taken screen.
 */
const props = withDefaults(defineProps<{ id: string; closeTo?: RouteLocationRaw }>(), { closeTo: () => ({ name: 'reports' }) })
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const report = ref<ReportDetail | null>(null)
const loadError = ref<string | null>(null)
const heading = ref<HTMLElement | null>(null)
const choosing = useSubmit()

const isOwner = computed(() => session.user?.role === 'owner')
const options = computed(() => report.value?.attachments.filter((attachment) => attachment.kind === 'option') ?? [])
const questionOpen = computed(() => report.value?.status === 'vraag open')
const canChoose = computed(() => questionOpen.value && (report.value?.mine === true || isOwner.value))
/** Screenshots that can still be added: the reporter or the owner, until done or rejected, at most 5 (ADR 0040). */
const screenshotsLeft = computed(() => {
  const current = report.value
  if (current === null || current.status === 'klaar' || current.status === 'afgewezen' || !(current.mine || isOwner.value)) return 0
  return Math.max(0, MAX_SCREENSHOTS - current.attachments.filter((attachment) => attachment.kind === 'screenshot').length)
})
/** The owner's reply answers a question a builder asked (ADR 0041). */
const ownerAnswers = computed(() => isOwner.value && report.value?.open_question?.owner_answers === true)
/** The reporter answers in the question block; a second reply box below would only confuse. */
const answersAbove = computed(() => report.value?.open_question != null && report.value.mine)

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
    <div class="panel-head">
      <h2
        id="report-heading"
        ref="heading"
        tabindex="-1"
      >
        <span class="code">{{ report?.code ?? 'Taak' }}</span> {{ report?.title }}
      </h2>
      <RouterLink
        :to="props.closeTo"
        class="close"
        aria-label="Taak sluiten"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="20"
          height="20"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
        ><path d="M6 6l12 12M18 6L6 18" /></svg>
      </RouterLink>
    </div>
    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Taak laden mislukt: {{ loadError }}
    </p>
    <p
      v-else-if="report === null"
      class="hint"
    >
      Taak laden…
    </p>
    <template v-else>
      <ReportTesting
        :report="report"
        @changed="onChanged"
      />
      <ReportOpenQuestion
        :report="report"
        :has-options="options.length > 0"
        @changed="onChanged"
      />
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
      <ReportFacts :report="report" />
      <details
        v-if="screenshotsLeft > 0"
        class="add-shot-wrap"
      >
        <summary>Schermafbeelding toevoegen</summary>
        <ReportScreenshotAdd
          :key="report.id"
          :report-id="report.id"
          :remaining="screenshotsLeft"
          @changed="onChanged"
        />
      </details>
      <ReportTimeline :comments="report.comments" />
      <ReportComposer
        v-if="!answersAbove"
        :report-id="report.id"
        :people="report.people"
        :answers-question="questionOpen && (report.mine || ownerAnswers)"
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

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: var(--text-lg);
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

.add-shot-wrap > summary {
  cursor: pointer;
  min-height: var(--target-min);
  display: flex;
  align-items: center;
  font-weight: 600;
}
</style>
