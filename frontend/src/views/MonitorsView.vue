<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { errorLabel, listMonitors, worstState, type Monitor } from '@/api/monitors'
import MonitorState from '@/components/monitors/MonitorState.vue'
import { formatDateTime } from '@/format'
import { isMember } from '@/session'

/**
 * Status (ADR 0071): one row per monitored application with its state, uptime and last check. The owner adds and
 * edits monitors in the side panel; a member sees the monitors of their projects, read-only. The list refreshes every
 * minute, so a check that finished meanwhile shows without reloading.
 */
const route = useRoute()
const monitors = ref<Monitor[] | null>(null)
const loadError = ref<string | null>(null)
let timer: ReturnType<typeof setInterval> | null = null

const selectedId = computed(() => (typeof route.params.monitorId === 'string' ? route.params.monitorId : null))
const panelOpen = computed(() => route.name === 'monitor' || route.name === 'monitor-new')
const worst = computed(() => worstState(monitors.value ?? []))
const summary = computed(() => {
  const list = monitors.value ?? []
  const down = list.filter((monitor) => monitor.state === 'down').length
  if (list.length === 0) return null
  if (down > 0) return `${String(down)} van ${String(list.length)} niet bereikbaar`
  if (worst.value === 'degraded') return 'Alles bereikbaar, een deel beperkt'
  if (worst.value === null) return 'Alle controles staan uit'
  if (worst.value === 'unknown') return 'Nog niet alles gecontroleerd'
  return `Alle ${String(list.filter((monitor) => monitor.enabled !== false).length)} werken`
})

async function load(): Promise<void> {
  try {
    monitors.value = await listMonitors()
    loadError.value = null
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(async () => {
  await load()
  timer = setInterval(load, 60_000)
})
onBeforeUnmount(() => {
  if (timer !== null) clearInterval(timer)
})

function onSaved(monitor: Monitor): void {
  const list = monitors.value ?? []
  const index = list.findIndex((item) => item.id === monitor.id)
  monitors.value = index === -1 ? [...list, monitor].sort((a, b) => a.name.localeCompare(b.name, 'nl')) : list.map((item) => (item.id === monitor.id ? { ...item, ...monitor } : item))
}

function onDeleted(id: string): void {
  monitors.value = (monitors.value ?? []).filter((item) => item.id !== id)
}

function percent(value: number | null): string {
  return value === null ? '–' : `${String(value).replace('.', ',')}%`
}
</script>

<template>
  <div class="head">
    <h1>Status</h1>
    <RouterLink
      v-if="!isMember"
      :to="{ name: 'monitor-new' }"
      class="btn btn-primary"
    >
      Nieuwe monitor
    </RouterLink>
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
        Status laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="monitors === null"
        class="hint"
      >
        Status laden…
      </p>
      <p
        v-else-if="monitors.length === 0"
        class="hint"
      >
        <template v-if="isMember">
          Er zijn geen applicaties gekoppeld aan jouw projecten.
        </template>
        <template v-else>
          Nog geen monitors. Een monitor controleert elk kwartier een beveiligde health-API of een gewone URL; voeg er een toe met "Nieuwe monitor".
        </template>
      </p>
      <template v-else>
        <p
          v-if="summary"
          class="summary"
          role="status"
        >
          <MonitorState :state="worst ?? 'unknown'" />
          <span>{{ summary }}</span>
        </p>
        <ul class="monitors">
          <li
            v-for="monitor in monitors"
            :key="monitor.id"
            class="monitor"
            :class="{ selected: monitor.id === selectedId }"
          >
            <div class="monitor-head">
              <h2>{{ monitor.name }}</h2>
              <RouterLink
                v-if="!isMember"
                :to="{ name: 'monitor', params: { monitorId: monitor.id } }"
                class="btn-link settings"
                :aria-label="`${monitor.name} instellen`"
                :aria-current="monitor.id === selectedId ? 'true' : undefined"
              >
                Instellen
              </RouterLink>
            </div>
            <MonitorState :state="monitor.state" />
            <p
              v-if="monitor.muted_until"
              class="hint"
            >
              Gedempt tot {{ formatDateTime(monitor.muted_until) }}
            </p>
            <p
              v-if="monitor.last_error && monitor.state !== 'up'"
              class="form-error"
            >
              {{ errorLabel(monitor.last_error) }}
            </p>
            <p class="hint">
              <template v-if="monitor.project">
                {{ monitor.project.label }} ·
              </template>
              <template v-if="monitor.last_checked_at">
                gecontroleerd {{ formatDateTime(monitor.last_checked_at) }}
              </template>
              <template v-else>
                nog niet gecontroleerd
              </template>
              <template v-if="monitor.enabled === false">
                · staat uit
              </template>
            </p>
            <p class="figures">
              <span>24 uur <strong>{{ percent(monitor.uptime_24h) }}</strong></span>
              <span>7 dagen <strong>{{ percent(monitor.uptime_7d) }}</strong></span>
              <span v-if="monitor.app_version">versie <strong>{{ monitor.app_version }}</strong></span>
            </p>
          </li>
        </ul>
      </template>
    </div>
    <RouterView
      v-if="!isMember"
      v-slot="{ Component }"
    >
      <component
        :is="Component"
        v-if="Component"
        :key="String(route.params.monitorId ?? 'nieuw')"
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

.head .btn {
  display: inline-flex;
  align-items: center;
  text-decoration: none;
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

.summary {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin: 0;
  font-weight: 600;
}

.monitors {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.monitor {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}

.monitor.selected {
  outline: 2px solid var(--color-accent);
}

.monitor-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: 1.0625rem;
  overflow-wrap: anywhere;
}

.settings {
  display: inline-flex;
  align-items: center;
}

.figures {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.figures strong {
  color: var(--color-text);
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
