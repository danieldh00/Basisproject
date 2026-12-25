<script setup lang="ts">
import { computed } from 'vue'

import { errorLabel, listMonitors, worstState } from '@/api/monitors'
import MonitorState from '@/components/monitors/MonitorState.vue'
import { formatDateTime } from '@/format'

import { clientFor } from '../client'
import { useLive } from '../live'

/**
 * Status (ADR 0071): every monitored application of the projects the user has rights on, with state, uptime and the
 * last check; several per project are possible. The owner sees all of them. Read-only: monitors are managed on the
 * desktop. Built on the same list endpoint as the desktop; the server only returns what the user may see.
 */
const client = clientFor('projects')
const monitors = useLive(() => listMonitors(client))
const worst = computed(() => worstState(monitors.data.value ?? []))
const down = computed(() => (monitors.data.value ?? []).filter((monitor) => monitor.state === 'down').length)

function percent(value: number | null): string {
  return value === null ? '–' : `${String(value).replace('.', ',')}%`
}
</script>

<template>
  <main class="page wide">
    <p
      v-if="monitors.error.value && monitors.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ monitors.error.value }}
    </p>
    <p
      v-else-if="monitors.loading.value"
      class="hint"
    >
      Laden…
    </p>
    <p
      v-if="monitors.data.value && monitors.data.value.length > 0"
      class="summary"
      role="status"
    >
      <MonitorState :state="worst ?? 'unknown'" />
      <span>{{ down > 0 ? `${down} van ${monitors.data.value.length} niet bereikbaar` : `${monitors.data.value.length} applicaties` }}</span>
    </p>
    <ul class="list">
      <li
        v-for="monitor in monitors.data.value ?? []"
        :key="monitor.id"
        class="row static"
      >
        <span class="grow">
          <span class="title">{{ monitor.name }}</span>
          <span class="meta">
            <template v-if="monitor.project">{{ monitor.project.label }} · </template>
            <template v-if="monitor.last_checked_at">gecontroleerd {{ formatDateTime(monitor.last_checked_at) }}</template>
            <template v-else>nog niet gecontroleerd</template>
          </span>
          <span
            v-if="monitor.last_error && monitor.state !== 'up'"
            class="meta bad"
          >{{ errorLabel(monitor.last_error) }}</span>
          <span
            v-if="monitor.muted_until"
            class="meta"
          >Gedempt tot {{ formatDateTime(monitor.muted_until) }}</span>
          <span class="meta">24 uur {{ percent(monitor.uptime_24h) }} · 7 dagen {{ percent(monitor.uptime_7d) }}<template v-if="monitor.app_version"> · versie {{ monitor.app_version }}</template></span>
        </span>
        <MonitorState :state="monitor.state" />
      </li>
    </ul>
    <p
      v-if="monitors.data.value?.length === 0"
      class="hint"
    >
      Er zijn geen applicaties gekoppeld aan jouw projecten.
    </p>
  </main>
</template>

<style scoped>
.summary {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin: 0 0 12px;
  font-weight: 600;
}

.static {
  cursor: default;
}

.bad {
  color: var(--color-danger);
}
</style>
