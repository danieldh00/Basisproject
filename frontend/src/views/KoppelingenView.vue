<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchGithubApp, githubFlowErrorLabel, type GithubAppStatus } from '@/api/github'
import { formatDateTime } from '@/format'

/**
 * Koppelingen (ADR 0021): one card per kind of koppeling, settings in the side panel. GitHub is set up here as a
 * GitHub App; external sources keep their own screen (with the token per source in its panel).
 */
const route = useRoute()
const github = ref<GithubAppStatus | null>(null)
const loadError = ref<string | null>(null)
// The panel reports newer state (e.g. after a GitHub callback); a slower initial load must not overwrite it.
let panelReported = false

const panelOpen = computed(() => typeof route.name === 'string' && route.name.startsWith('github-koppeling'))

onMounted(async () => {
  try {
    const status = await fetchGithubApp()
    if (!panelReported) github.value = status
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

const githubSummary = computed(() => {
  const status = github.value
  if (status === null) return null
  if (status.pending === 'creating') return 'De app wordt aangemaakt…'
  if (status.pending === 'installing') return 'De installatie wordt gecontroleerd…'
  if (status.error !== null) return githubFlowErrorLabel(status.error)
  if (status.app === null) return 'Niet gekoppeld.'
  if (status.installation === null) return 'App aangemaakt; kies nog welke repo\'s.'
  const since = status.installation.installed_at === null ? '' : ` sinds ${formatDateTime(status.installation.installed_at)}`
  return `Gekoppeld met ${status.installation.account ?? 'GitHub'}${since}.`
})

function onChanged(status: GithubAppStatus): void {
  panelReported = true
  github.value = status
}
</script>

<template>
  <div class="head">
    <h1>Koppelingen</h1>
  </div>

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
        Koppelingen laden mislukt: {{ loadError }}
      </p>
      <ul class="cards">
        <li
          class="card-item"
          :class="{ selected: panelOpen }"
        >
          <div class="card-head">
            <h2>GitHub</h2>
            <RouterLink
              :to="{ name: 'github-koppeling' }"
              class="btn-link"
              aria-label="GitHub instellen"
              :aria-current="panelOpen ? 'true' : undefined"
            >
              Instellen
            </RouterLink>
          </div>
          <p class="hint">
            Repo's die je kiest worden projecten; hun issues worden taken.
          </p>
          <p
            v-if="githubSummary !== null"
            :class="github?.error ? 'form-error' : 'status'"
          >
            {{ githubSummary }}
          </p>
          <p
            v-else-if="loadError === null"
            class="hint"
          >
            Laden…
          </p>
        </li>
        <li class="card-item">
          <div class="card-head">
            <h2>Externe bronnen</h2>
            <RouterLink
              :to="{ name: 'external-sources' }"
              class="btn-link"
            >
              Naar Bronnen
            </RouterLink>
          </div>
          <p class="hint">
            Andere apps met een admin-API. Het token stel je per bron in, onder "Toegang" in het paneel.
          </p>
        </li>
      </ul>
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :status="github"
        class="panel-area"
        @changed="onChanged"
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
  border-radius: 10px;
  background: var(--color-surface);
  box-shadow: 0 1px 2px rgb(41 37 36 / 8%);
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
