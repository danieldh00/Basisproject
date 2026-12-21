<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchDashboard, type Dashboard } from '@/api/dashboard'
import { ApiError } from '@/api/errors'
import type { Idea } from '@/api/ideas'
import { projectStatuses, projectStatusLabels } from '@/api/projects'
import { listMonitors, sslDaysLeft, SSL_WARN_DAYS, worstState, type Monitor } from '@/api/monitors'
import IdeaStatusPill from '@/components/ideas/IdeaStatusPill.vue'
import QuickCapture from '@/components/ideas/QuickCapture.vue'
import MonitorState from '@/components/monitors/MonitorState.vue'
import ProjectCard from '@/components/projects/ProjectCard.vue'
import { formatDateTime, formatLongDate, greeting } from '@/format'
import { session } from '@/session'

/**
 * Start screen "Vandaag" (P3, design A): greeting, key figures per status, the active projects and the
 * newest open ideas with quick capture. One request (GET /api/dashboard); cards and ideas open on their own screens.
 */
const IDEAS_SHOWN = 5

const dashboard = ref<Dashboard | null>(null)
const loadError = ref<string | null>(null)
/** The status monitor (ADR 0071); stays empty without monitors or when loading fails, the tile then does not show. */
const monitors = ref<Monitor[]>([])
/** Refreshed when the tab becomes visible again, so a start screen left open shows today's greeting and date. */
const now = ref(new Date())

function onVisibilityChange(): void {
  if (document.visibilityState === 'visible') now.value = new Date()
}

const title = computed(() => {
  const name = session.user?.name.split(' ')[0]
  return name ? `${greeting(now.value)}, ${name}` : greeting(now.value)
})

const summary = computed(() => {
  const active = dashboard.value?.project_counts.active
  if (active === undefined) return formatLongDate(now.value)
  return `${formatLongDate(now.value)} · ${String(active)} ${active === 1 ? 'actief project' : 'actieve projecten'}`
})

/** A captured idea goes on top right away; the list keeps its fixed length. */
function onIdeaCreated(idea: Idea): void {
  if (dashboard.value === null) return
  dashboard.value.recent_ideas = [idea, ...dashboard.value.recent_ideas].slice(0, IDEAS_SHOWN)
}

/** How many active projects the list leaves out (the API caps it). */
const moreActive = computed(() => {
  if (dashboard.value === null) return 0
  return dashboard.value.project_counts.active - dashboard.value.active_projects.length
})

/** Monitors that are down or limited, or whose certificate expires soon, with the reason in words. */
const attention = computed(() =>
  monitors.value.flatMap((monitor) => {
    if (monitor.state === 'down' || monitor.state === 'degraded') return [{ id: monitor.id, name: monitor.name, note: monitor.state === 'down' ? 'niet bereikbaar' : 'beperkt' }]
    const days = sslDaysLeft(monitor)
    if (days !== null && days <= SSL_WARN_DAYS) return [{ id: monitor.id, name: monitor.name, note: days < 0 ? 'certificaat verlopen' : `certificaat verloopt over ${String(days)} dagen` }]
    return []
  }),
)

onMounted(async () => {
  document.addEventListener('visibilitychange', onVisibilityChange)
  void listMonitors().then(
    (list) => {
      monitors.value = list
    },
    () => undefined,
  )
  try {
    dashboard.value = await fetchDashboard()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', onVisibilityChange)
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
      v-if="monitors.length > 0"
      class="status-tile card"
      aria-labelledby="home-status"
    >
      <div class="section-head">
        <h2 id="home-status">
          Status
        </h2>
        <RouterLink
          :to="{ name: 'monitors' }"
          class="section-link"
        >
          Alle applicaties
        </RouterLink>
      </div>
      <MonitorState :state="worstState(monitors) ?? 'unknown'" />
      <p
        v-if="attention.length === 0"
        class="hint"
      >
        {{ monitors.length }} {{ monitors.length === 1 ? 'applicatie' : 'applicaties' }} onder controle, geen aandachtspunten.
      </p>
      <ul
        v-else
        class="attention"
      >
        <li
          v-for="item in attention"
          :key="item.id"
        >
          <strong>{{ item.name }}</strong>: {{ item.note }}
        </li>
      </ul>
    </section>

    <div class="columns">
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

      <section
        class="ideas"
        aria-labelledby="home-ideas"
      >
        <div class="section-head">
          <h2 id="home-ideas">
            Laatste ideeën
          </h2>
          <RouterLink
            :to="{ name: 'ideas' }"
            class="section-link"
          >
            Alle ideeën
          </RouterLink>
        </div>
        <QuickCapture @created="onIdeaCreated" />
        <p
          v-if="dashboard.recent_ideas.length === 0"
          class="hint"
        >
          Nog geen open ideeën.
        </p>
        <ul
          v-else
          class="idea-list"
        >
          <li
            v-for="idea in dashboard.recent_ideas"
            :key="idea.id"
          >
            <span class="idea-code">{{ idea.code }}</span>
            <RouterLink
              :to="{ name: 'idea', params: { id: idea.id } }"
              class="idea-title"
            >
              {{ idea.title }}
            </RouterLink>
            <IdeaStatusPill :status="idea.status" />
            <span class="idea-date">{{ formatDateTime(idea.created_at) }}</span>
          </li>
        </ul>
      </section>
    </div>
  </template>
</template>

<style scoped>
.status-tile {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding: 16px;
}

.status-tile .section-head {
  align-self: stretch;
}

.attention {
  margin: 0;
  padding-left: 20px;
}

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

.columns {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 20px;
}

.active,
.ideas {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}

.active {
  flex: 3 1 560px;
}

.ideas {
  flex: 2 1 340px;
}

.idea-list {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
  list-style: none;
}

.idea-list > li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  padding: 10px 0;
  border-top: 1px solid var(--color-border);
}

.idea-code,
.idea-date {
  font-size: 0.75rem;
  color: var(--color-text-muted);
}

.idea-code {
  font-weight: 600;
}

.idea-title {
  flex: 1 1 180px;
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  color: var(--color-text);
  font-weight: 500;
  text-decoration: none;
  overflow-wrap: anywhere;
}

.idea-title:hover {
  text-decoration: underline;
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
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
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
