<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { addTaskComment, listTaskComments, type TaskComment } from '@/api/tasks'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * The conversation of a task (ADR 0037), shown while its card is open: what a builder (a Claude) asked or reported,
 * and a box for the owner's reply. Text only, never HTML. Loads when the card opens; a reply is added at the bottom.
 */
const props = defineProps<{ projectId: string; taskId: string }>()
const emit = defineEmits<{ added: [] }>()

const comments = ref<TaskComment[] | null>(null)
const loadError = ref<string | null>(null)
const body = ref('')
const { busy, error, fieldError, attempt } = useSubmit()

onMounted(async () => {
  try {
    comments.value = await listTaskComments(props.projectId, props.taskId)
  } catch {
    loadError.value = 'Reacties laden lukte niet.'
  }
})

async function onSubmit(): Promise<void> {
  const text = body.value.trim()
  if (text === '') return
  const created = await attempt(() => addTaskComment(props.projectId, props.taskId, text))
  if (created !== null) {
    body.value = ''
    comments.value = [...(comments.value ?? []), created]
    emit('added')
  }
}
</script>

<template>
  <section
    class="conversation"
    aria-label="Reacties"
  >
    <h5 class="heading">
      Reacties
    </h5>
    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      {{ loadError }}
    </p>
    <ol
      v-else-if="comments && comments.length > 0"
      class="lines"
    >
      <li
        v-for="comment in comments"
        :key="comment.id"
      >
        <p class="who">
          <strong>{{ comment.author ?? 'Onbekend' }}</strong>
          <span
            v-if="comment.via === 'mcp'"
            class="via"
          >via Claude</span>
          <time :datetime="comment.created_at">{{ formatDateTime(comment.created_at) }}</time>
        </p>
        <p class="body">
          {{ comment.body }}
        </p>
      </li>
    </ol>
    <p
      v-else-if="comments"
      class="empty"
    >
      Nog geen reacties.
    </p>
    <form
      class="reply"
      novalidate
      @submit.prevent="onSubmit"
    >
      <label
        class="label"
        :for="`task-reply-${taskId}`"
      >Reageren</label>
      <textarea
        :id="`task-reply-${taskId}`"
        v-model="body"
        class="input"
        rows="2"
        maxlength="5000"
      />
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
          class="btn btn-secondary"
          :disabled="busy || body.trim() === ''"
        >
          Reactie plaatsen
        </button>
      </div>
    </form>
  </section>
</template>

<style scoped>
.conversation {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 4px;
  padding-top: 10px;
  border-top: 1px solid var(--color-border);
}

.heading {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 600;
}

.lines {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.lines li {
  padding: 8px 10px;
  border-radius: var(--radius-sm);
  background: var(--color-bg);
}

.who {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 8px;
  margin: 0;
  font-size: 0.75rem;
}

.who time {
  color: var(--color-text-muted);
}

.via {
  padding: 0 6px;
  border-radius: 999px;
  background: #ede9fe;
  color: #5b21b6;
  font-weight: 600;
}

.body {
  margin: 2px 0 0;
  font-size: 0.8125rem;
  line-height: 1.4;
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.empty {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}

.reply {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.label {
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}

textarea.input {
  resize: vertical;
  min-height: 56px;
  font: inherit;
}
</style>
