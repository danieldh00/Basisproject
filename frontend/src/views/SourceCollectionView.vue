<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  fetchSource,
  listRecords,
  sourceErrorLabel,
  startSourceSync,
  type ExternalSource,
  type RecordPage,
} from '@/api/externalSources'
import { exportCollection } from '@/components/external/exportCollection'
import RecordTable from '@/components/external/RecordTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * One collection of an external source (design A: table + side panel, same layout as projects and ideas).
 * Everything on screen comes from the source's /meta (ADR 0018). Tabs switch collections of the same source.
 */
const props = defineProps<{ sourceId: string; collection: string }>()
const route = useRoute()

const PER_PAGE = 25
const POLL_MS = 3000
const POLL_TRIES = 40

const source = ref<ExternalSource | null>(null)
const page = ref<RecordPage | null>(null)
const loadError = ref<string | null>(null)
const search = ref('')
const deleted = ref(false)
const pageNumber = ref(1)
const syncing = ref(false)
const syncMessage = ref<string | null>(null)
const exporting = useSubmit()
const exportMessage = ref<string | null>(null)

const selectedId = computed(() => (typeof route.params.recordId === 'string' ? route.params.recordId : null))
const panelOpen = computed(() => route.name === 'external-record' || route.name === 'external-record-new')
const meta = computed(() => page.value?.collection ?? null)
const syncError = computed(() => sourceErrorLabel(source.value?.sync_error ?? null))
// A new record has no row on the page until its create is done, so the source's own count of pending changes counts too.
const hasPending = computed(
  () => (source.value?.open_changes.pending ?? 0) > 0 || page.value?.data.some((record) => record.change?.status === 'pending') === true,
)
const query = computed(() => ({ q: search.value.trim(), deleted: deleted.value }))

let unmounted = false
let request = 0
let pollTimer: ReturnType<typeof setTimeout> | undefined
let pollsLeft = POLL_TRIES
let searchTimer: ReturnType<typeof setTimeout> | undefined
onUnmounted(() => {
  unmounted = true
  clearTimeout(pollTimer)
  clearTimeout(searchTimer)
})
const gone = (): boolean => unmounted

/** Loads the source (tabs, status) and the current page; late answers for an older request are dropped. */
async function load(withSource = false): Promise<void> {
  const mine = ++request
  try {
    const [nextSource, nextPage] = await Promise.all([
      withSource || source.value?.id !== props.sourceId ? fetchSource(props.sourceId) : Promise.resolve(source.value),
      listRecords(props.sourceId, props.collection, { ...query.value, page: pageNumber.value, perPage: PER_PAGE }),
    ])
    if (mine !== request || gone()) return
    source.value = nextSource
    page.value = nextPage
    loadError.value = null
  } catch (e) {
    if (mine !== request || gone()) return
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
  schedulePoll()
}

/** While a change is on its way, refresh so its status (and the new data) shows up without reloading the page. */
function schedulePoll(): void {
  clearTimeout(pollTimer)
  if (!hasPending.value || pollsLeft <= 0) return
  pollsLeft -= 1
  pollTimer = setTimeout(() => void load(true), POLL_MS)
}

watch(
  () => [props.sourceId, props.collection] as const,
  () => {
    search.value = ''
    deleted.value = false
    pageNumber.value = 1
    page.value = null
    void load(true)
  },
  { immediate: true },
)
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    pageNumber.value = 1
    void load()
  }, 300)
})
watch(deleted, () => {
  pageNumber.value = 1
  void load()
})

function goTo(next: number): void {
  pageNumber.value = next
  void load()
}

function onQueued(): void {
  pollsLeft = POLL_TRIES
  void load(true)
}

async function onSync(): Promise<void> {
  const before = source.value
  if (syncing.value || before === null) return
  syncing.value = true
  syncMessage.value = null
  try {
    await startSourceSync(before.id)
    for (let i = 0; i < 15; i++) {
      await new Promise((resolve) => setTimeout(resolve, 2000))
      if (gone()) return
      const now = await fetchSource(before.id)
      if (gone()) return
      if (now.sync_attempted_at !== before.sync_attempted_at) {
        await load(true)
        return
      }
    }
    syncMessage.value = 'De synchronisatie loopt nog. De lijst werkt zichzelf bij binnen 5 minuten.'
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    syncMessage.value = `Synchroniseren mislukt: ${e.userMessage}`
  } finally {
    syncing.value = false
  }
}

async function onExport(): Promise<void> {
  const current = source.value
  if (current === null) return
  exportMessage.value = null
  const count = await exporting.attempt(() => exportCollection(current.id, current.name, props.collection, query.value))
  if (count !== null) exportMessage.value = `${String(count)} records geëxporteerd.`
}
</script>

<template>
  <div class="head">
    <div class="title">
      <p class="crumb">
        <RouterLink :to="{ name: 'external-sources' }">
          Bronnen
        </RouterLink>
        <span aria-hidden="true"> / </span>{{ source?.name ?? '…' }}
      </p>
      <h1>{{ meta?.label ?? 'Collectie' }}</h1>
      <p
        v-if="source && meta"
        class="hint"
      >
        {{ meta.count }} records
        <template v-if="meta.synced_at">
          · bijgewerkt {{ formatDateTime(meta.synced_at) }}
        </template>
        <template v-if="source.contract_version">
          · contract {{ source.contract_version }}
        </template>
      </p>
    </div>
    <div class="actions">
      <button
        type="button"
        class="btn btn-secondary"
        :disabled="syncing || source === null || !source.enabled"
        @click="onSync"
      >
        {{ syncing ? 'Bezig…' : 'Nu synchroniseren' }}
      </button>
      <button
        type="button"
        class="btn btn-secondary"
        :disabled="exporting.busy.value || meta === null"
        @click="onExport"
      >
        Excel
      </button>
      <RouterLink
        v-if="meta?.creatable"
        :to="{ name: 'external-record-new', params: { sourceId, collection } }"
        class="btn btn-primary"
      >
        Nieuw record
      </RouterLink>
    </div>
  </div>

  <div
    class="notice"
    role="status"
  >
    <span
      v-if="syncError"
      class="form-error"
    >{{ syncError }}</span>
    <span
      v-if="syncMessage"
      class="form-error"
    >{{ syncMessage }}</span>
    <span
      v-if="exporting.error.value"
      class="form-error"
    >Exporteren mislukt: {{ exporting.error.value }}</span>
    <span
      v-if="exportMessage"
      class="hint"
    >{{ exportMessage }}</span>
  </div>

  <nav
    v-if="source && source.collections.length > 0"
    class="tabs"
    aria-label="Collecties"
  >
    <RouterLink
      v-for="item in source.collections"
      :key="item.name"
      :to="{ name: 'external-collection', params: { sourceId, collection: item.name } }"
      class="tab"
      :aria-current="item.name === collection ? 'page' : undefined"
    >
      {{ item.label }} <span class="count">{{ item.count }}<template v-if="!item.writable"> · alleen lezen</template></span>
    </RouterLink>
  </nav>

  <div
    class="layout"
    :class="{ 'with-panel': panelOpen }"
  >
    <div class="list-area">
      <div class="filters">
        <div class="form search">
          <label for="bron-zoeken">Zoeken</label>
          <input
            id="bron-zoeken"
            v-model="search"
            class="input"
            type="search"
            maxlength="100"
            autocomplete="off"
          >
        </div>
        <label class="toggle">
          <input
            v-model="deleted"
            type="checkbox"
          >
          Alleen verwijderde
        </label>
      </div>
      <p
        v-if="loadError"
        class="form-error"
        role="alert"
      >
        Laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="page === null"
        class="hint"
      >
        Records laden…
      </p>
      <template v-else>
        <p
          v-if="page.data.length === 0"
          class="hint"
        >
          {{ search || deleted ? 'Geen records gevonden.' : 'Nog geen records. Synchroniseer de bron of voeg er een toe.' }}
        </p>
        <RecordTable
          v-else
          :source-id="sourceId"
          :meta="page.collection"
          :records="page.data"
          :selected-id="selectedId"
        />
        <div
          v-if="page.meta.total > 0"
          class="pager"
        >
          <span class="hint">
            {{ (page.meta.page - 1) * page.meta.per_page + 1 }}–{{ Math.min(page.meta.total, page.meta.page * page.meta.per_page) }}
            van {{ page.meta.total }}
          </span>
          <span class="pager-buttons">
            <button
              type="button"
              class="btn-link"
              :disabled="page.meta.page <= 1"
              @click="goTo(page.meta.page - 1)"
            >
              Vorige
            </button>
            <button
              type="button"
              class="btn-link"
              :disabled="page.meta.page >= page.meta.last_page"
              @click="goTo(page.meta.page + 1)"
            >
              Volgende
            </button>
          </span>
        </div>
      </template>
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :meta="meta"
        :records="page?.data ?? null"
        class="panel-area"
        @queued="onQueued"
      />
    </RouterView>
  </div>
</template>

<style scoped>
.head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px 24px;
}

.title {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.title h1 {
  margin: 0;
}

.crumb {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.crumb a {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  color: inherit;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.actions .btn-primary {
  display: inline-flex;
  align-items: center;
  text-decoration: none;
}

.notice {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
}

.tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  border-bottom: 1px solid var(--color-border);
}

.tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: var(--target-min);
  padding: 0 14px;
  border-bottom: 2px solid transparent;
  color: var(--color-text-muted);
  text-decoration: none;
}

.tab[aria-current='page'] {
  border-bottom-color: var(--color-accent);
  color: var(--color-text);
  font-weight: 600;
}

.count {
  font-size: 0.8125rem;
  font-weight: 400;
  color: var(--color-text-muted);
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

.filters {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 8px 20px;
}

.search {
  flex: 1 1 240px;
}

.toggle {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.toggle input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.pager {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}

.pager-buttons {
  display: inline-flex;
  gap: 16px;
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
