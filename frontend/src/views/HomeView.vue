<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { fetchDashboard, type Dashboard } from '@/api/dashboard'
import { ApiError } from '@/api/errors'
import { listMonitors, type Monitor } from '@/api/monitors'
import { fetchPwaConfig, type PwaPartName } from '@/api/pwa'
import HomeTile from '@/components/home/HomeTile.vue'
import { tiles } from '@/components/home/tiles'
import { formatLongDate, greeting } from '@/format'
import { session } from '@/session'

/**
 * Start screen: a button per part of the dashboard with a line of figures (choice A, 2026-12-22). The buttons work at
 * once; the figures come in after that and never hold up a click.
 */
const dashboard = ref<Dashboard | null>(null)
const loadError = ref<string | null>(null)
/** The status monitor (ADR 0071) has its own request; when it fails only that line stays empty. */
const monitors = ref<Monitor[] | null>(null)
const parts = ref<readonly PwaPartName[] | null>(null)
/** Refreshed when the tab becomes visible again, so a start screen left open shows today's greeting, date and figures. */
const now = ref(new Date())

const title = computed(() => {
  const name = session.user?.name.split(' ')[0]
  return name ? `${greeting(now.value)}, ${name}` : greeting(now.value)
})
const buttons = computed(() => tiles({ dashboard: dashboard.value, monitors: monitors.value, parts: parts.value }))

async function load(): Promise<void> {
  void listMonitors().then(
    (list) => {
      monitors.value = list
    },
    () => undefined,
  )
  try {
    dashboard.value = await fetchDashboard()
    loadError.value = null
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

function onVisibilityChange(): void {
  if (document.visibilityState !== 'visible') return
  now.value = new Date()
  void load()
}

onMounted(() => {
  document.addEventListener('visibilitychange', onVisibilityChange)
  void load()
  void fetchPwaConfig().then(
    (config) => {
      parts.value = config.enabled ? config.parts : []
    },
    () => undefined,
  )
})

onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', onVisibilityChange)
})
</script>

<template>
  <div class="intro">
    <h1>{{ title }}</h1>
    <p class="hint">
      {{ formatLongDate(now) }}
    </p>
  </div>

  <p
    v-if="loadError"
    class="form-error"
    role="alert"
  >
    Cijfers laden mislukt: {{ loadError }}
  </p>
  <nav aria-label="Onderdelen">
    <ul class="tiles">
      <li
        v-for="tile in buttons"
        :key="tile.key"
      >
        <HomeTile :tile="tile" />
      </li>
    </ul>
  </nav>
</template>

<style scoped>
.intro {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.tiles {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: 16px;
  margin: 0;
  padding: 0;
  list-style: none;
}

@media (width < 720px) {
  .tiles {
    gap: 10px;
  }
}
</style>
