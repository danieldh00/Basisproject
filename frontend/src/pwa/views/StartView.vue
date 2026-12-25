<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { listMonitors, worstState } from '@/api/monitors'
import { listProjects, showsProgress } from '@/api/projects'
import MonitorState from '@/components/monitors/MonitorState.vue'
import { listReports } from '@/api/reports'
import { greeting } from '@/format'
import { session } from '@/session'

import { clientFor } from '../client'
import { useLive } from '../live'
import { hasPart } from '../state'

/**
 * Start (ADR 0053): the active projects and the open questions in one look, with the tiles in the lower half, within
 * thumb reach. Built on the list endpoints that every role already has; no start-screen endpoint of its own.
 */
const client = clientFor('start')
const projects = useLive(() => listProjects({ status: 'active' }, client))
const reports = useLive(() => (hasPart('reports') ? listReports('open', client) : Promise.resolve([])))

const monitors = useLive(() => (hasPart('projects') ? listMonitors(client) : Promise.resolve([])))
const monitorsDown = computed(() => (monitors.data.value ?? []).filter((monitor) => monitor.state === 'down').length)

const questions = computed(() => (reports.data.value ?? []).filter((report) => report.status === 'vraag open' || (report.status === 'te testen' && report.waiting_on === 'you')))
const firstName = computed(() => session.user?.name.split(/\s+/)[0] ?? '')
const shown = computed(() => (projects.data.value ?? []).slice(0, 5))
</script>

<template>
  <main class="page wide start">
    <h1>{{ greeting(new Date()) }}, {{ firstName }}</h1>
    <p
      v-if="projects.error.value && projects.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ projects.error.value }}
    </p>
    <section v-if="(monitors.data.value ?? []).length > 0">
      <RouterLink
        :to="{ name: 'status' }"
        class="row"
      >
        <span class="grow">
          <span class="title">Status</span>
          <span class="meta">{{ monitorsDown > 0 ? `${monitorsDown} van ${(monitors.data.value ?? []).length} niet bereikbaar` : `${(monitors.data.value ?? []).length} applicaties` }}</span>
        </span>
        <MonitorState :state="worstState(monitors.data.value ?? []) ?? 'unknown'" />
      </RouterLink>
    </section>
    <section v-if="shown.length > 0">
      <h2>Actieve projecten</h2>
      <ul class="list">
        <li
          v-for="project in shown"
          :key="project.id"
        >
          <RouterLink
            :to="{ name: 'project', params: { id: project.id } }"
            class="row"
          >
            <span class="grow">
              <span class="title">{{ project.name }}</span>
              <span class="meta">{{ project.tasks_done }}/{{ project.tasks_total }} taken</span>
            </span>
            <span
            v-if="showsProgress(project)"
            class="pill"
          >{{ project.progress }}%</span>
          </RouterLink>
        </li>
      </ul>
    </section>
    <p
      v-else-if="!projects.loading.value"
      class="hint"
    >
      Geen actieve projecten.
    </p>
    <div class="tiles">
      <RouterLink
        v-if="hasPart('reports')"
        :to="{ name: 'reports' }"
        class="tile"
        :class="{ hot: questions.length > 0 }"
      >
        <span class="figure">{{ questions.length }}</span>
        <span>Open vragen</span>
      </RouterLink>
      <RouterLink
        v-if="hasPart('projects')"
        :to="{ name: 'projects' }"
        class="tile"
      >
        <span class="figure">{{ projects.data.value?.length ?? '–' }}</span>
        <span>Actieve projecten</span>
      </RouterLink>
      <RouterLink
        v-if="hasPart('capture')"
        :to="{ name: 'capture' }"
        class="tile"
      >
        <span class="figure">+</span>
        <span>Vastleggen</span>
      </RouterLink>
    </div>
  </main>
</template>

<style scoped>
.start {
  min-height: calc(100dvh - var(--header-h) - var(--safe-top));
}

/* Lower half: the tiles sit at the bottom, above the tab bar. */
.tiles {
  margin-top: auto;
}

@media (width >= 744px) and (height >= 600px) {
  .tiles {
    margin-top: 0;
  }
}
</style>
