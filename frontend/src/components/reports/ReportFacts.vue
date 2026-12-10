<script setup lang="ts">
import MarkdownText from '@/components/common/MarkdownText.vue'
import { computed } from 'vue'

import { attachmentUrl, safePrUrl, type ReportDetail } from '@/api/reports'
import { formatDateTime } from '@/format'

import ReportStatusPill from './ReportStatusPill.vue'

/** What was reported: status and details, the text, PR and outcome, and the screenshots. Text only, never HTML. */
const props = defineProps<{ report: ReportDetail }>()

const screenshots = computed(() => props.report.attachments.filter((attachment) => attachment.kind === 'screenshot'))

/** A long description hides once a conversation is going on or a question is open; it stays one click away. */
const descriptionOpen = computed(() => props.report.comments.length === 0 && props.report.open_question == null)
</script>

<template>
  <div class="facts-block">
      <p class="meta">
        <ReportStatusPill :status="props.report.status" />
        <span>{{ props.report.type }} · {{ props.report.priority }}</span>
        <span v-if="props.report.project">{{ props.report.project }}</span>
        <span v-if="props.report.page">pagina: {{ props.report.page }}</span>
        <span v-if="props.report.device">{{ props.report.device }}</span>
        <span>door {{ props.report.reporter ?? 'onbekend' }}, {{ formatDateTime(props.report.created_at) }}</span>
      </p>
      <details
        class="description"
        :open="descriptionOpen"
      >
        <summary>Beschrijving van de melding</summary>
        <MarkdownText
          class="body"
          :text="props.report.body"
        />
      </details>
      <p
        v-if="props.report.pr"
        class="facts"
      >
        PR #{{ props.report.pr.number }}
        <a
          v-if="safePrUrl(props.report.pr.url)"
          :href="safePrUrl(props.report.pr.url) ?? undefined"
          target="_blank"
          rel="noopener noreferrer"
        >bekijken op GitHub</a>
      </p>
      <p
        v-if="props.report.version"
        class="facts"
      >
        Klaar in versie {{ props.report.version }}
      </p>
      <p
        v-if="props.report.rejection_reason"
        class="facts"
      >
        Afgewezen: {{ props.report.rejection_reason }}
      </p>
      <ul
        v-if="screenshots.length > 0"
        class="shots"
        aria-label="Schermafbeeldingen"
      >
        <li
          v-for="(shot, index) in screenshots"
          :key="shot.id"
        >
          <a
            :href="attachmentUrl(props.report.id, shot.id)"
            target="_blank"
            rel="noopener noreferrer"
          >
            <img
              :src="attachmentUrl(props.report.id, shot.id)"
              :alt="shot.title ? `Schermafbeelding ${index + 1}: ${shot.title}` : `Schermafbeelding ${index + 1}`"
              :width="shot.width"
              :height="shot.height"
              loading="lazy"
            >
          </a>
          <p
            v-if="shot.title"
            class="caption"
          >
            {{ shot.title }}
          </p>
        </li>
      </ul>
  </div>
</template>

<style scoped>
.description > summary {
  cursor: pointer;
  min-height: var(--target-min);
  display: flex;
  align-items: center;
  font-weight: 600;
}

.facts-block {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  margin: 0;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}

.body {
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.facts {
  margin: 0;
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}

.shots {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.shots a {
  display: block;
  border-radius: var(--radius-sm);
  overflow: hidden;
  background: var(--color-column);
}

.caption {
  margin: 4px 0 0;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.shots img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 4 / 3;
  object-fit: cover;
}
</style>
