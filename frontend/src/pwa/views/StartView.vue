<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchDashboard } from '@/api/dashboard'
import { listMonitors } from '@/api/monitors'
import { listProjects, showsProgress } from '@/api/projects'
import { listReports, waitsFor } from '@/api/reports'
import TileGrid from '@/components/home/TileGrid.vue'
import { formatLongDate, greeting } from '@/format'
import { session } from '@/session'

import { clientFor } from '../client'
import { useLive } from '../live'
import { startTiles } from '../start-tiles'
import { hasPart, pwaConfig } from '../state'

/**
 * Start (ADR 0053, 0107): a tile per part the user may open, what waits for you lit, and the active projects below. Built on
 * the list endpoints that every role already has; the figures of the dashboard are for the owner only.
 */
const client = clientFor('start')
const projects = useLive(() => listProjects({ status: 'active' }, client))
const reports = useLive(() => (hasPart('reports') ? listReports('open', client) : Promise.resolve([])))
const monitors = useLive(() => (hasPart('projects') ? listMonitors(client) : Promise.resolve([])))
const dashboard = useLive(() => (session.user?.role === 'owner' ? fetchDashboard(client) : Promise.resolve(null)))

const buttons = computed(() => {
  const open = reports.data.value
  return startTiles({
    dashboard: dashboard.data.value,
    monitors: monitors.data.value,
    parts: pwaConfig.parts,
    wineCellar: session.user?.role === 'owner' || session.user?.role === 'recipes',
    tasks: open === null ? null : { open: open.length, waiting: open.filter((report) => waitsFor(report)).length },
    activeProjects: projects.data.value?.length ?? null,
  })
})
const firstName = computed(() => session.user?.name.split(/\s+/)[0] ?? '')
const shown = computed(() => (projects.data.value ?? []).slice(0, 5))
</script>

<template>
  <main class="page wide start">
    <div class="intro">
      <h1>{{ greeting(new Date()) }}, {{ firstName }}</h1>
      <p class="hint">
        {{ formatLongDate(new Date()) }}
      </p>
    </div>
    <p
      v-if="projects.error.value && projects.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ projects.error.value }}
    </p>
    <TileGrid :tiles="buttons" />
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
  </main>
</template>

<style scoped>
.intro h1 {
  font-size: var(--text-2xl);
  line-height: 1.2;
}

.intro .hint {
  margin: 4px 0 0;
}
</style>
