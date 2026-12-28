<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { listProjects, restoreProject, type Project } from '@/api/projects'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/** Archived projects with a restore button. Nothing is ever deleted (ADR 0014). */
const emit = defineEmits<{ restored: [project: Project] }>()

const projects = ref<Project[] | null>(null)
const loadError = ref<string | null>(null)
const { attempt, busy, error } = useSubmit()

onMounted(async () => {
  try {
    projects.value = await listProjects({ archived: true })
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

async function onRestore(project: Project): Promise<void> {
  const restored = await attempt(() => restoreProject(project.id))
  if (restored !== null) {
    projects.value = (projects.value ?? []).filter((p) => p.id !== project.id)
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
      v-else-if="projects === null"
      class="hint"
    >
      Archief laden…
    </p>
    <p
      v-else-if="projects.length === 0"
      class="hint"
    >
      Er zijn geen gearchiveerde projecten.
    </p>
    <ul
      v-else
      class="rows"
    >
      <li
        v-for="project in projects"
        :key="project.id"
        class="row"
      >
        <span class="text">
          <span class="code">{{ project.code }}</span>
          <span class="name">{{ project.name }}</span>
          <span
            v-if="project.archived_at"
            class="hint"
          >gearchiveerd {{ formatDateTime(project.archived_at) }}</span>
        </span>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="busy"
          :aria-label="`${project.code} terugzetten`"
          @click="onRestore(project)"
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
