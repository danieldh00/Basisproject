<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchDashboard, type Dashboard } from '@/api/dashboard'
import { ApiError } from '@/api/errors'
import { projectStatuses, projectStatusLabels } from '@/api/projects'
import ProjectCard from '@/components/projects/ProjectCard.vue'
import { formatLongDate, greeting } from '@/format'
import { session } from '@/session'

/**
 * Start screen "Vandaag" (P3, design A): greeting, key figures per status and the active projects.
 * Read-only; one request (GET /api/dashboard). Cards open the project on the board.
 */
const dashboard = ref<Dashboard | null>(null)
const loadError = ref<string | null>(null)
const now = new Date()

const title = computed(() => {
  const name = session.user?.name.split(' ')[0]
  return name ? `${greeting(now)}, ${name}` : greeting(now)
})

const summary = computed(() => {
  const active = dashboard.value?.project_counts.active
  if (active === undefined) return formatLongDate(now)
  return `${formatLongDate(now)} · ${String(active)} ${active === 1 ? 'actief project' : 'actieve projecten'}`
})

/** How many active projects the list leaves out (the API caps it). */
const moreActive = computed(() => {
  if (dashboard.value === null) return 0
  return dashboard.value.project_counts.active - dashboard.value.active_projects.length
})

onMounted(async () => {
  try {
    dashboard.value = await fetchDashboard()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <div class="intro">
    <h1>{{ title }}</h1>
    <p class="hint">
      {{ summary }}
    </p>
  </div>

  <p
    v-if="loadError"
    class="form-error"
    role="alert"
  >
    Overzicht laden mislukt: {{ loadError }}
  </p>
  <p
    v-else-if="dashboard === null"
    class="hint"
  >
    Overzicht laden…
  </p>
  <template v-else>
    <dl
      class="figures"
      aria-label="Projecten per status"
    >
      <div
        v-for="status in projectStatuses"
        :key="status"
        class="figure"
      >
        <dt>{{ projectStatusLabels[status] }}</dt>
        <dd>{{ dashboard.project_counts[status] }}</dd>
      </div>
    </dl>

    <section
      class="active"
      aria-labelledby="home-active"
    >
      <div class="section-head">
        <h2 id="home-active">
          Actieve projecten
        </h2>
        <RouterLink
          :to="{ name: 'projects' }"
          class="section-link"
        >
          Naar het bord
        </RouterLink>
      </div>
      <p
        v-if="dashboard.active_projects.length === 0"
        class="hint"
      >
        Geen actieve projecten. Zet een project op Actief via <RouterLink :to="{ name: 'projects' }">
          het bord
        </RouterLink>.
      </p>
      <ul
        v-else
        class="cards"
      >
        <li
          v-for="project in dashboard.active_projects"
          :key="project.id"
        >
          <ProjectCard
            :project="project"
            :selected="false"
          />
        </li>
      </ul>
      <p
        v-if="moreActive > 0"
        class="hint"
      >
        En nog {{ moreActive }} op <RouterLink :to="{ name: 'projects' }">
          het bord
        </RouterLink>.
      </p>
    </section>
  </template>
</template>

<style scoped>
.intro {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.figures {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 12px;
  margin: 0;
}

.figure {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 16px;
  border-radius: var(--radius-md);
  background: var(--color-surface);
  box-shadow: 0 1px 2px rgb(41 37 36 / 8%);
}

.figure dt {
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}

.figure dd {
  margin: 0;
  font-size: 2rem;
  font-weight: 700;
  line-height: 1.1;
}

.active {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.section-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 4px 16px;
}

h2 {
  margin: 0;
  font-size: 1.125rem;
}

.section-link {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  font-size: 0.875rem;
}

.cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cards > li {
  display: flex;
  flex-direction: column;
}
</style>
