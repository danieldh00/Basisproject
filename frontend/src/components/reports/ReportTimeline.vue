<script setup lang="ts">
import type { ReportComment } from '@/api/reports'
import { formatDateTime } from '@/format'

/** The conversation: replies as messages, status changes as quiet lines in between. Text only, never HTML. */
const props = defineProps<{ comments: readonly ReportComment[] }>()
</script>

<template>
  <ol
    class="timeline"
    aria-label="Gesprek"
  >
    <li
      v-for="comment in props.comments"
      :key="comment.id"
      :class="comment.kind"
    >
      <template v-if="comment.kind === 'comment'">
        <p class="who">
          <strong>{{ comment.author ?? 'Onbekend' }}</strong>
          <time :datetime="comment.created_at">{{ formatDateTime(comment.created_at) }}</time>
        </p>
        <p class="body">
          {{ comment.body }}
        </p>
      </template>
      <p
        v-else
        class="status-line"
      >
        {{ comment.body }} <span class="who-inline">({{ comment.author ?? 'Onbekend' }}, {{ formatDateTime(comment.created_at) }})</span>
      </p>
    </li>
  </ol>
</template>

<style scoped>
.timeline {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.comment {
  padding: 10px 14px;
  border-radius: 10px;
  background: var(--color-bg);
}

.who {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  margin: 0;
  font-size: 0.8125rem;
}

.who time,
.who-inline {
  color: var(--color-text-muted);
}

.body {
  margin: 4px 0 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.status-line {
  margin: 0;
  padding: 0 14px;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}
</style>
