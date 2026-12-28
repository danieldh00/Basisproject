<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { listIdeas, restoreIdea, type Idea } from '@/api/ideas'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/** Archived ideas with a restore button. Nothing is ever deleted (ADR 0015). */
const emit = defineEmits<{ restored: [idea: Idea] }>()

const ideas = ref<Idea[] | null>(null)
const loadError = ref<string | null>(null)
const { attempt, busy, error } = useSubmit()

onMounted(async () => {
  try {
    ideas.value = await listIdeas({ archived: true })
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

async function onRestore(idea: Idea): Promise<void> {
  const restored = await attempt(() => restoreIdea(idea.id))
  if (restored !== null) {
    ideas.value = (ideas.value ?? []).filter((i) => i.id !== idea.id)
    emit('restored', restored)
  }
}
</script>

<template>
  <section
    class="archive card"
    aria-labelledby="archief-titel"
  >
    <h2 id="archief-titel">
      Archief
    </h2>
    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      {{ loadError }}
    </p>
    <p
      v-else-if="ideas === null"
      class="hint"
    >
      Archief laden…
    </p>
    <p
      v-else-if="ideas.length === 0"
      class="hint"
    >
      Er zijn geen gearchiveerde ideeën.
    </p>
    <ul
      v-else
      class="rows"
    >
      <li
        v-for="idea in ideas"
        :key="idea.id"
        class="row"
      >
        <span class="text">
          <span class="code">{{ idea.code }}</span>
          <span class="name">{{ idea.title }}</span>
          <span
            v-if="idea.archived_at"
            class="hint"
          >gearchiveerd {{ formatDateTime(idea.archived_at) }}</span>
        </span>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="busy"
          :aria-label="`${idea.code} terugzetten`"
          @click="onRestore(idea)"
        >
          Terugzetten
        </button>
      </li>
    </ul>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      Terugzetten mislukt: {{ error }}
    </p>
  </section>
</template>

<style scoped>
.archive {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 20px;
}

h2 {
  margin: 0;
  font-size: var(--text-lg);
}

.rows {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
  list-style: none;
}

.row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
  padding: 10px 0;
  border-top: 1px solid var(--color-border);
}

.text {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 12px;
  min-width: 0;
}

.code {
  font-size: var(--text-xs);
  font-weight: 600;
  color: var(--color-text-muted);
}

.name {
  font-weight: 500;
  overflow-wrap: anywhere;
}
</style>
