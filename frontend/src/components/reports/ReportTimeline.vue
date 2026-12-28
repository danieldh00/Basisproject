<script setup lang="ts">
import MarkdownText from '@/components/common/MarkdownText.vue'
import { computed } from 'vue'

import { authorNote, type ReportComment } from '@/api/reports'
import { formatDateTime } from '@/format'

/**
 * The conversation: replies as messages, status changes as quiet lines in between. Text only, never HTML. A line placed
 * by a Claude (builder account or through the AI connection) says so next to the name (ADR 0033).
 */
const props = defineProps<{ comments: readonly ReportComment[] }>()

const EDIT_LINE = 'Melding aangepast'

/** Consecutive "Melding aangepast" lines collapse into one line with a count; the latest one stays visible. */
const rows = computed(() => {
  const result: { comment: ReportComment; edits: number }[] = []
  for (const comment of props.comments) {
    const previous = result[result.length - 1]
    if (previous && comment.kind !== 'comment' && previous.comment.kind !== 'comment'
      && comment.body.startsWith(EDIT_LINE) && previous.comment.body.startsWith(EDIT_LINE)) {
      result[result.length - 1] = { comment, edits: previous.edits + 1 }
    } else {
      result.push({ comment, edits: 1 })
    }
  }
  return result
})
</script>

<template>
  <ol
    class="timeline"
    aria-label="Gesprek"
  >
    <li
      v-for="{ comment, edits } in rows"
      :key="comment.id"
      :class="comment.kind"
    >
      <template v-if="comment.kind === 'comment'">
        <p class="who">
          <strong>{{ comment.author ?? 'Onbekend' }}</strong>
          <span
            v-if="authorNote(comment.author_role, comment.via)"
            class="via"
          >{{ authorNote(comment.author_role, comment.via) }}</span>
          <time :datetime="comment.created_at">{{ formatDateTime(comment.created_at) }}</time>
        </p>
        <MarkdownText
          class="body"
          :text="comment.body"
          :tags="comment.mentions"
        />
      </template>
      <p
        v-else
        class="status-line"
      >
        <template v-if="edits > 1">
          Melding {{ edits }}× aangepast.
        </template>
        <template v-else>
          {{ comment.body }}
        </template> <span class="who-inline">({{ comment.author ?? 'Onbekend' }}<template v-if="authorNote(comment.author_role, comment.via)">, {{ authorNote(comment.author_role, comment.via) }}</template>, {{ formatDateTime(comment.created_at) }})</span>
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
  border-radius: var(--radius-sm);
  background: var(--color-bg);
}

.who {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--text-sm);
}

.who time,
.who-inline {
  color: var(--color-text-muted);
}

.via {
  padding: 0 8px;
  border-radius: var(--radius-pill);
  background: var(--tone-purple-bg);
  color: var(--tone-purple-text);
  font-weight: 600;
}

.body {
  margin: 4px 0 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.status-line {
  margin: 0;
  padding: 0 14px;
  font-size: var(--text-sm);
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}
</style>
