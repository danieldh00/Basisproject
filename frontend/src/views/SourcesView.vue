<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { listSources, sourceErrorLabel, type ExternalSource } from '@/api/externalSources'
import { formatDateTime } from '@/format'

/**
 * External sources (ADR 0018): one card per source with its status and collections; each collection opens its own
 * table screen. Under Instellingen (`manage`, ADR 0025) the same cards also lead to the settings in the side panel;
 * the daily screen in the main menu only shows the data.
 */
const props = withDefaults(defineProps<{ manage?: boolean }>(), { manage: false })
const route = useRoute()
const sources = ref<ExternalSource[] | null>(null)
const loadError = ref<string | null>(null)

const selectedId = computed(() => (typeof route.params.sourceId === 'string' ? route.params.sourceId : null))
const panelOpen = computed(() => route.name === 'external-source' || route.name === 'external-source-new')

onMounted(async () => {
  try {
    sources.value = await listSources()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

function onSaved(source: ExternalSource): void {
  const list = sources.value ?? []
  const index = list.findIndex((item) => item.id === source.id)
  sources.value = index === -1 ? [...list, source].sort((a, b) => a.name.localeCompare(b.name, 'nl')) : list.map((item) => (item.id === source.id ? source : item))
}

function onDeleted(id: string): void {
  sources.value = (sources.value ?? []).filter((item) => item.id !== id)
}

function openCount(source: ExternalSource): number {
  return source.open_changes.pending + source.open_changes.conflict + source.open_changes.failed
}
</script>

<template>
  <div class="head">
    <h1>Bronnen</h1>
    <RouterLink
      v-if="props.manage"
      :to="{ name: 'external-source-new' }"
      class="btn btn-primary"
    >
      Nieuwe bron
    </RouterLink>
    <RouterLink
      v-else
      :to="{ name: 'external-sources-manage' }"
      class="btn btn-secondary"
    >
      Bronnen beheren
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
        Bronnen laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="sources === null"
        class="hint"
      >
        Bronnen laden…
      </p>
      <p
        v-else-if="sources.length === 0"
        class="hint"
      >
        Nog geen bronnen. Een bron is een andere app met een admin-API; voeg er een toe met
        {{ props.manage ? '"Nieuwe bron"' : '"Bronnen beheren"' }}.
      </p>
      <ul
        v-else
        class="sources"
      >
        <li
          v-for="source in sources"
          :key="source.id"
          class="source"
          :class="{ selected: source.id === selectedId }"
        >
          <div class="source-head">
            <h2>{{ source.name }}</h2>
            <RouterLink
              v-if="props.manage"
              :to="{ name: 'external-source', params: { sourceId: source.id } }"
              class="btn-link settings"
              :aria-label="`${source.name} instellen`"
              :aria-current="source.id === selectedId ? 'true' : undefined"
            >
              Instellen
            </RouterLink>
          </div>
          <p class="hint">
            <template v-if="!source.enabled">
              Uitgeschakeld ·
            </template>
            <template v-if="source.last_sync_at">
              bijgewerkt {{ formatDateTime(source.last_sync_at) }}
            </template>
            <template v-else>
              nog niet gesynchroniseerd
            </template>
            <template v-if="openCount(source) > 0">
              · {{ openCount(source) }} open wijziging{{ openCount(source) === 1 ? '' : 'en' }}
            </template>
          </p>
          <p
            v-if="source.sync_error"
            class="form-error"
          >
            {{ sourceErrorLabel(source.sync_error) }}
          </p>
          <ul
            v-if="source.collections.length > 0"
            class="collections"
          >
            <li
              v-for="item in source.collections"
              :key="item.name"
            >
              <RouterLink
                :to="{ name: 'external-collection', params: { sourceId: source.id, collection: item.name } }"
                class="collection"
              >
                {{ item.label }} <span class="count">{{ item.count }}</span>
              </RouterLink>
            </li>
          </ul>
        </li>
      </ul>
    </div>
    <RouterView
      v-if="props.manage"
      v-slot="{ Component }"
    >
      <component
        :is="Component"
        v-if="Component"
        :sources="sources"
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

.sources {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.source {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}

.source.selected {
  outline: 2px solid var(--color-accent);
}

.source-head {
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

.collections {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.collection {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: var(--target-min);
  padding: 0 14px;
  border-radius: var(--radius-pill);
  background: var(--color-column);
  color: var(--color-text);
  text-decoration: none;
}

.count {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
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
