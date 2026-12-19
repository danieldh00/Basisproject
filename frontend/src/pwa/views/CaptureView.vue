<script setup lang="ts">
import { computed, ref } from 'vue'

import { createIdea } from '@/api/ideas'
import { listProjects } from '@/api/projects'
import { createTask } from '@/api/tasks'
import { useSubmit } from '@/composables/useSubmit'

import { clientFor } from '../client'
import { useLive } from '../live'
import { offline, useDirty } from '../state'

/**
 * Vastleggen (ADR 0053), mobile only: a thought as an idea, or a task on a project, in two taps. Writes are disabled
 * offline and never queued, so nothing can be saved twice.
 */
const client = clientFor('capture')
const kind = ref<'idea' | 'task'>('idea')
const title = ref('')
const description = ref('')
const projectId = ref('')
const done = ref<string | null>(null)
const { busy, error, run } = useSubmit()
const projects = useLive(() => listProjects({ status: 'active' }, client), 300_000)

useDirty(() => title.value.trim() !== '' || description.value.trim() !== '')

const target = computed(() => projectId.value || projects.data.value?.[0]?.id || '')

async function save(): Promise<void> {
  const value = title.value.trim()
  if (value === '' || offline.value) return
  done.value = null
  const ok = await run(() =>
    kind.value === 'idea'
      ? createIdea({ title: value, description: description.value.trim() || null }, client)
      : createTask(target.value, { title: value, description: description.value.trim() || null }, client),
  )
  if (!ok) return
  title.value = ''
  description.value = ''
  done.value = kind.value === 'idea' ? 'Idee opgeslagen.' : 'Taak toegevoegd.'
}
</script>

<template>
  <main class="page">
    <div
      class="segmented"
      role="group"
      aria-label="Wat leg je vast?"
    >
      <button
        type="button"
        :aria-pressed="kind === 'idea'"
        @click="kind = 'idea'"
      >
        Idee
      </button>
      <button
        type="button"
        :aria-pressed="kind === 'task'"
        @click="kind = 'task'"
      >
        Taak
      </button>
    </div>
    <form
      class="form"
      @submit.prevent="save"
    >
      <div v-if="kind === 'task'">
        <label for="project">Project</label>
        <select
          id="project"
          v-model="projectId"
          class="input"
        >
          <option
            v-for="project in projects.data.value ?? []"
            :key="project.id"
            :value="project.id"
          >
            {{ project.name }}
          </option>
        </select>
      </div>
      <div>
        <label for="title">Titel</label>
        <input
          id="title"
          v-model="title"
          class="input"
          maxlength="500"
          required
        >
      </div>
      <div>
        <label for="description">Toelichting (optioneel)</label>
        <textarea
          id="description"
          v-model="description"
          class="input"
        />
      </div>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="done"
        role="status"
      >
        {{ done }}
      </p>
      <button
        type="submit"
        class="btn primary"
        :disabled="busy || offline || title.trim() === '' || (kind === 'task' && target === '')"
      >
        Opslaan
      </button>
    </form>
  </main>
</template>
