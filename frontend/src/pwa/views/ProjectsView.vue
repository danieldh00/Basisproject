<script setup lang="ts">
import { RouterLink } from 'vue-router'

import { listProjects, projectStatusLabels, showsProgress } from '@/api/projects'

import { clientFor } from '../client'
import { useLive } from '../live'

/** Projects (ADR 0053): one row per project, tap for the task board. */
const client = clientFor('projects')
const projects = useLive(() => listProjects({}, client))
</script>

<template>
  <main class="page wide">
    <p
      v-if="projects.error.value && projects.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ projects.error.value }}
    </p>
    <p
      v-else-if="projects.loading.value"
      class="hint"
    >
      Laden…
    </p>
    <ul class="list">
      <li
        v-for="project in projects.data.value ?? []"
        :key="project.id"
      >
        <RouterLink
          :to="{ name: 'project', params: { id: project.id } }"
          class="row"
        >
          <span class="grow">
            <span class="title">{{ project.name }}</span>
            <span class="meta">{{ projectStatusLabels[project.status] }} · {{ project.tasks_done }}/{{ project.tasks_total }} taken</span>
          </span>
          <span
            v-if="showsProgress(project)"
            class="pill"
          >{{ project.progress }}%</span>
        </RouterLink>
      </li>
    </ul>
    <p
      v-if="projects.data.value?.length === 0"
      class="hint"
    >
      Nog geen projecten.
    </p>
  </main>
</template>
