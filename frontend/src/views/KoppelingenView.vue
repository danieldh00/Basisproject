<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import { listBuilderTokens } from '@/api/builderTokens'
import { ApiError } from '@/api/errors'
import { fetchGithubApp, githubFlowErrorLabel, type GithubAppStatus } from '@/api/github'
import { fetchHouseConnection, houseErrorLabel, type HouseConnection } from '@/api/house'
import { fetchMicrosoft, microsoftErrorLabel, type MicrosoftStatus } from '@/api/microsoft'
import { formatDateTime } from '@/format'

/**
 * Koppelingen (ADR 0021): one card per kind of koppeling, settings in the side panel. GitHub is set up here as a
 * GitHub App; bouwtokens give builder accounts access to the AI-koppeling (ADR 0034). Part of Instellingen
 * (ADR 0025); external sources have their own part there.
 */
const route = useRoute()
const github = ref<GithubAppStatus | null>(null)
const loadError = ref<string | null>(null)
// The panel reports newer state (e.g. after a GitHub callback); a slower initial load must not overwrite it.
let panelReported = false

const githubOpen = computed(() => typeof route.name === 'string' && route.name.startsWith('github-koppeling'))
const tokensOpen = computed(() => route.name === 'bouwtokens')
const microsoftOpen = computed(() => route.name === 'microsoft-koppeling')
const houseOpen = computed(() => route.name === 'home-assistant-koppeling')
const panelOpen = computed(() => githubOpen.value || tokensOpen.value || microsoftOpen.value || houseOpen.value)
/** undefined: not loaded (yet); null: not connected. */
const house = ref<HouseConnection | null | undefined>(undefined)
const microsoft = ref<MicrosoftStatus | null>(null)
/** Number of active bouwtokens; null while loading or when loading failed. */
const activeTokens = ref<number | null>(null)

onMounted(async () => {
  const [status, tokens, microsoftStatus, houseConnection] = await Promise.allSettled([fetchGithubApp(), listBuilderTokens(), fetchMicrosoft(), fetchHouseConnection()])
  if (houseConnection.status === 'fulfilled' && house.value === undefined) house.value = houseConnection.value
  if (microsoftStatus.status === 'fulfilled' && microsoft.value === null) microsoft.value = microsoftStatus.value
  if (status.status === 'fulfilled') {
    if (!panelReported) github.value = status.value
  } else {
    loadError.value = status.reason instanceof ApiError ? status.reason.userMessage : 'Onbekende fout'
  }
  // The panel reports a newer count once it is open; a slower list must not overwrite it.
  if (tokens.status === 'fulfilled' && activeTokens.value === null) activeTokens.value = tokens.value.filter((token) => token.active).length
})

const tokensSummary = computed(() => {
  if (activeTokens.value === null) return null
  if (activeTokens.value === 0) return 'Geen actieve bouwtokens.'
  return activeTokens.value === 1 ? '1 actief bouwtoken.' : `${String(activeTokens.value)} actieve bouwtokens.`
})

const microsoftSummary = computed(() => {
  const status = microsoft.value
  if (status === null) return null
  if (status.flow.step !== null) return 'De koppeling wordt ingericht…'
  const error = microsoftErrorLabel(status.flow.error ?? status.connection?.error ?? null)
  if (error !== null) return error
  if (status.connection === null) return 'Niet gekoppeld.'
  if (status.connection.stage === 'verified') return `Actief via ${status.connection.mailbox}.`
  return `Nog niet af (${status.connection.mailbox}).`
})

const houseSummary = computed(() => {
  if (house.value === undefined) return null
  if (house.value === null) return 'Niet gekoppeld.'
  return houseErrorLabel(house.value.error) ?? 'Gekoppeld.'
})

function onHouseSaved(connection: HouseConnection | null): void {
  house.value = connection
}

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

function onChanged(update: GithubAppStatus | MicrosoftStatus | number): void {
  if (typeof update === 'number') {
    activeTokens.value = update
    return
  }
  if ('flow' in update) {
    microsoft.value = update
    return
  }
  panelReported = true
  github.value = update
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
          :class="{ selected: githubOpen }"
        >
          <div class="card-head">
            <h2>GitHub</h2>
            <RouterLink
              :to="{ name: 'github-koppeling' }"
              class="btn-link"
              aria-label="GitHub instellen"
              :aria-current="githubOpen ? 'true' : undefined"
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
        <li
          class="card-item"
          :class="{ selected: microsoftOpen }"
        >
          <div class="card-head">
            <h2>Microsoft 365</h2>
            <RouterLink
              :to="{ name: 'microsoft-koppeling' }"
              class="btn-link"
              aria-label="Microsoft 365 instellen"
              :aria-current="microsoftOpen ? 'true' : undefined"
            >
              Instellen
            </RouterLink>
          </div>
          <p class="hint">
            Gedeeld postvak: mail van het dashboard gaat vanaf dat adres en een antwoord per mail komt als reactie bij de melding.
          </p>
          <p
            v-if="microsoftSummary !== null"
            :class="microsoft?.flow.error || microsoft?.connection?.error ? 'form-error' : 'status'"
          >
            {{ microsoftSummary }}
          </p>
        </li>
        <li
          class="card-item"
          :class="{ selected: houseOpen }"
        >
          <div class="card-head">
            <h2>Home Assistant</h2>
            <RouterLink
              :to="{ name: 'home-assistant-koppeling' }"
              class="btn-link"
              aria-label="Home Assistant instellen"
              :aria-current="houseOpen ? 'true' : undefined"
            >
              Instellen
            </RouterLink>
          </div>
          <p class="hint">
            Live waarden voor de huispagina, die je in Home Assistant als webpagina toont.
          </p>
          <p
            v-if="houseSummary !== null"
            :class="house?.error ? 'form-error' : 'status'"
          >
            {{ houseSummary }}
          </p>
        </li>
        <li
          class="card-item"
          :class="{ selected: tokensOpen }"
        >
          <div class="card-head">
            <h2>Bouwtokens</h2>
            <RouterLink
              :to="{ name: 'bouwtokens' }"
              class="btn-link"
              aria-label="Bouwtokens beheren"
              :aria-current="tokensOpen ? 'true' : undefined"
            >
              Beheren
            </RouterLink>
          </div>
          <p class="hint">
            Laat de eigen Claude van een bouwer (zoals een geplande taak) via de AI-koppeling werken.
          </p>
          <p
            v-if="tokensSummary !== null"
            class="status"
          >
            {{ tokensSummary }}
          </p>
        </li>
      </ul>
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        v-bind="githubOpen ? { status: github } : {}"
        class="panel-area"
        @changed="onChanged"
        @saved="onHouseSaved"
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
