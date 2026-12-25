<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { listProjects, type Project } from '@/api/projects'
import { listUsers, type User } from '@/api/users'

/**
 * Gebruikers (ADR 0026, part of Instellingen): the owner and the members, with per member the projects they see.
 * One card per account, the side panel creates or edits a member.
 */
const route = useRoute()
const users = ref<User[] | null>(null)
const projects = ref<Project[]>([])
const loadError = ref<string | null>(null)

const panelOpen = computed(() => route.name === 'user' || route.name === 'user-new')
const selectedId = computed(() => (typeof route.params.userId === 'string' ? route.params.userId : null))
const projectNames = computed(() => new Map(projects.value.map((project) => [project.id, project.name])))

onMounted(async () => {
  try {
    const [loadedUsers, loadedProjects] = await Promise.all([listUsers(), listProjects()])
    users.value = loadedUsers
    projects.value = loadedProjects
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

/** Short text under a member: which projects, or that they see nothing yet. */
function projectSummary(user: User): string {
  if (user.role === 'owner') return 'Eigenaar: ziet en beheert alles.'
  if (user.role === 'recipes') return 'Recepten: eigen recepten en wijnkelder in de app, los van de jouwe.'
  const prefix = user.role === 'builder' ? 'Bouwer: ' : ''
  if (user.project_ids.length === 0) return `${prefix}nog geen projecten.`
  return prefix + user.project_ids.map((id) => (projectNames.value.get(id) ?? 'onbekend project') + (user.tester_project_ids.includes(id) ? ' (tester)' : '')).join(', ')
}

function statusLabel(user: User): string {
  if (user.blocked_at !== null) return 'Geblokkeerd'
  return user.two_factor_enabled ? 'Actief' : 'Nog niet ingesteld'
}

function onDeleted(id: string): void {
  users.value = (users.value ?? []).filter((user) => user.id !== id)
}

function onSaved(saved: User): void {
  const list = users.value ?? []
  const index = list.findIndex((user) => user.id === saved.id)
  users.value = index === -1 ? [...list, saved] : list.map((user) => (user.id === saved.id ? saved : user))
}
</script>

<template>
  <div class="head">
    <h1>Gebruikers</h1>
    <RouterLink
      :to="{ name: 'user-new' }"
      class="btn btn-primary"
    >
      Gebruiker toevoegen
    </RouterLink>
  </div>
  <p class="hint intro">
    Een gebruiker ziet alleen de projecten die je hier aanvinkt, en verder niets. Tweestapsverificatie is verplicht.
  </p>

  <div
    class="layout"
    :class="{ 'with-panel': panelOpen }"
  >
    <div class="list-area">
      <p
        v-if="loadError"
        class="form-error"
        role="alert"
      >
        Gebruikers laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="users === null"
        class="hint"
      >
        Gebruikers laden…
      </p>
      <ul
        v-else
        class="cards"
      >
        <li
          v-for="user in users"
          :key="user.id"
          class="card-item"
          :class="{ selected: selectedId === user.id }"
        >
          <div class="card-head">
            <h2>{{ user.name }}</h2>
            <RouterLink
              v-if="user.role !== 'owner'"
              :to="{ name: 'user', params: { userId: user.id } }"
              class="btn-link"
              :aria-label="`${user.name} bewerken`"
              :aria-current="selectedId === user.id ? 'true' : undefined"
            >
              Bewerken
            </RouterLink>
          </div>
          <p class="hint">
            {{ user.email }} · {{ statusLabel(user) }}
          </p>
          <p class="status">
            {{ projectSummary(user) }}
          </p>
        </li>
      </ul>
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component && users !== null"
        :user="users.find((user) => user.id === selectedId) ?? null"
        :projects="projects"
        class="panel-area"
        @saved="onSaved"
        @deleted="onDeleted"
      />
    </RouterView>
  </div>
</template>

<style scoped>
.head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 24px;
}

.intro {
  margin: 4px 0 16px;
}

.layout {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.list-area {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
}

.cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.card-item {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}

.card-item.selected {
  outline: 2px solid var(--color-accent);
}

.card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.card-head .btn-link {
  display: inline-flex;
  align-items: center;
}

h2 {
  margin: 0;
  font-size: 1.0625rem;
}

.hint,
.status {
  margin: 0;
  overflow-wrap: anywhere;
}

.panel-area {
  order: -1;
}

@media (width >= 1024px) {
  .layout.with-panel {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 400px;
    align-items: start;
  }

  .panel-area {
    order: 0;
    position: sticky;
    top: 16px;
  }
}
</style>
