<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'

import { isSearchable } from '@/api/search'
import { useSearch } from '@/composables/useSearch'

import MarkedText from './MarkedText.vue'
import { toGroups } from './results'

/**
 * Search field in the header (design "Zoeken A"): results per kind while typing, arrows and Enter to open one,
 * Enter without a choice opens the full result page. "/" anywhere outside a field jumps here.
 */
const router = useRouter()
const route = useRoute()

const input = ref<HTMLInputElement | null>(null)
const term = ref('')
const open = ref(false)
const active = ref(-1)

const query = computed(() => ({ q: term.value, limit: 5 }))
const { result, error, busy } = useSearch(query)

const groups = computed(() => (result.value === null ? [] : toGroups(result.value)))
const hits = computed(() => groups.value.flatMap((group) => group.hits))
const searchable = computed(() => isSearchable({ q: term.value }))
const showList = computed(() => open.value && searchable.value)
/** The hits plus the "all results" row at the end, the order the arrow keys walk through. */
const optionCount = computed(() => hits.value.length + 1)
const allIndex = computed(() => hits.value.length)

const status = computed(() => {
  if (!showList.value) return ''
  if (error.value !== null) return `Zoeken mislukt: ${error.value}`
  if (result.value === null || busy.value) return 'Zoeken…'
  return hits.value.length === 0 ? 'Niets gevonden.' : `${String(hits.value.length)} resultaten.`
})

const optionId = (index: number) => `global-search-option-${String(index)}`
const indexOf = (key: string) => hits.value.findIndex((hit) => hit.key === key)

watch(term, () => {
  open.value = true
  active.value = -1
})
watch(hits, () => {
  if (active.value >= optionCount.value) active.value = -1
})
// A navigation (also via a result) closes the list.
watch(
  () => route.fullPath,
  () => {
    open.value = false
  },
)

async function go(to: RouteLocationRaw): Promise<void> {
  open.value = false
  term.value = ''
  input.value?.blur()
  await router.push(to)
}

function showAll(): Promise<void> {
  const q = term.value.trim()
  return go({ name: 'search', query: { q } })
}

function choose(index: number): Promise<void> {
  const hit = hits.value[index]
  return hit === undefined ? showAll() : go(hit.to)
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    if (!searchable.value) return
    event.preventDefault()
    open.value = true
    const step = event.key === 'ArrowDown' ? 1 : -1
    active.value = (active.value + step + optionCount.value + 1) % (optionCount.value + 1)
    if (active.value === optionCount.value) active.value = -1
  } else if (event.key === 'Enter') {
    if (!searchable.value) return
    event.preventDefault()
    void (active.value >= 0 ? choose(active.value) : showAll())
  } else if (event.key === 'Escape') {
    if (showList.value) open.value = false
    else term.value = ''
  }
}

/** "/" focuses the field, unless the owner is typing somewhere. */
function onGlobalKeydown(event: KeyboardEvent): void {
  if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return
  const target = event.target
  if (target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) return
  event.preventDefault()
  input.value?.focus()
}

onMounted(() => {
  window.addEventListener('keydown', onGlobalKeydown)
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onGlobalKeydown)
})
</script>

<template>
  <div
    class="search-box"
    role="search"
  >
    <label
      for="global-search"
      class="visually-hidden"
    >Zoeken in projecten, taken en ideeën</label>
    <input
      id="global-search"
      ref="input"
      v-model="term"
      class="input"
      type="search"
      role="combobox"
      maxlength="100"
      autocomplete="off"
      spellcheck="false"
      placeholder="Zoeken…"
      aria-autocomplete="list"
      aria-controls="global-search-results"
      aria-keyshortcuts="/"
      :aria-expanded="showList ? 'true' : 'false'"
      :aria-activedescendant="showList && active >= 0 ? optionId(active) : undefined"
      @keydown="onKeydown"
      @focus="open = true"
      @blur="open = false"
    >
    <kbd
      class="shortcut"
      aria-hidden="true"
    >/</kbd>
    <div
      v-show="showList"
      id="global-search-results"
      data-layout-ignore
      class="dropdown"
      role="listbox"
      aria-label="Zoekresultaten"
      @mousedown.prevent
    >
      <div
        v-for="group in groups"
        :key="group.kind"
        role="group"
        :aria-labelledby="`global-search-${group.kind}`"
      >
        <p
          :id="`global-search-${group.kind}`"
          class="group-title"
          role="presentation"
        >
          {{ group.title }}
        </p>
        <div
          v-for="hit in group.hits"
          :id="optionId(indexOf(hit.key))"
          :key="hit.key"
          role="option"
          class="option"
          :class="{ active: indexOf(hit.key) === active }"
          :aria-selected="indexOf(hit.key) === active ? 'true' : 'false'"
          @click="choose(indexOf(hit.key))"
          @mousemove="active = indexOf(hit.key)"
        >
          <span class="code">{{ hit.code }}</span>
          <span
            class="label"
            :class="{ done: hit.done }"
          ><MarkedText
            :text="hit.label"
            :term="term"
          /></span>
          <span
            v-if="hit.meta"
            class="meta"
          >{{ hit.meta }}</span>
        </div>
      </div>
      <p
        v-if="result !== null && hits.length === 0 && !busy"
        class="empty"
        role="presentation"
      >
        Niets gevonden.
      </p>
      <div
        :id="optionId(allIndex)"
        role="option"
        class="option all"
        :class="{ active: active === allIndex }"
        :aria-selected="active === allIndex ? 'true' : 'false'"
        @click="showAll"
        @mousemove="active = allIndex"
      >
        Alle resultaten (Enter)
      </div>
    </div>
    <p
      class="visually-hidden"
      aria-live="polite"
    >
      {{ status }}
    </p>
  </div>
</template>

<style scoped>
.search-box {
  position: relative;
  flex: 0 1 320px;
  min-width: 0;
}

.input {
  box-sizing: border-box;
  width: 100%;
  padding-right: 36px;
  border-color: transparent;
  border-radius: var(--radius-pill);
  background: var(--color-surface);
}

.shortcut {
  position: absolute;
  top: 50%;
  right: 14px;
  padding: 0 6px;
  border: 1px solid var(--color-border-strong);
  border-radius: 4px;
  color: var(--color-text-muted);
  font: inherit;
  font-size: var(--text-xs);
  transform: translateY(-50%);
  pointer-events: none;
}

.dropdown {
  position: absolute;
  z-index: 20;
  top: calc(100% + 6px);
  right: 0;
  left: 0;
  min-width: min(420px, calc(100vw - 2 * var(--space-page)));
  max-height: min(70vh, 520px);
  overflow-y: auto;
  padding: 4px 0;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  box-shadow: var(--shadow-float);
}

.group-title {
  margin: 0;
  padding: 10px 16px 4px;
  color: var(--color-text-muted);
  font-size: var(--text-xs);
  font-weight: 600;
}

.option {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 10px;
  min-height: var(--target-min);
  box-sizing: border-box;
  padding: 10px 16px;
  cursor: pointer;
}

.option.active {
  background: var(--color-raised);
}

.code,
.meta {
  color: var(--color-text-muted);
  font-size: var(--text-xs);
  font-variant-numeric: tabular-nums;
}

.label {
  flex: 1 1 160px;
  min-width: 0;
  overflow-wrap: anywhere;
}

.label.done {
  text-decoration: line-through;
}

.empty {
  margin: 0;
  padding: 10px 16px;
  color: var(--color-text-muted);
}

.all {
  border-top: 1px solid var(--color-border);
  color: var(--color-accent);
  font-weight: 500;
}

/* Narrow screens: the field gets its own row under the brand. */
@media (width < 720px) {
  .search-box {
    flex: 1 1 100%;
    order: 3;
  }

  .dropdown {
    min-width: 0;
  }
}
</style>
