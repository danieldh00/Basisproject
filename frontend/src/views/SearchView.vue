<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { minSearchLength } from '@/api/search'
import MarkedText from '@/components/search/MarkedText.vue'
import { toGroups } from '@/components/search/results'
import TagFilter from '@/components/tags/TagFilter.vue'
import TagList from '@/components/tags/TagList.vue'
import { useSearch } from '@/composables/useSearch'
import { useTags } from '@/composables/useTags'

/**
 * All results of a search (Enter in the header field), per kind, with archived items and a tag filter.
 * The term and tags live in the address (`?q=…&tag=…`), so the page can be bookmarked and the back button works.
 */
const route = useRoute()
const router = useRouter()
const { tags: knownTags } = useTags()

const queryTags = (): string[] => {
  const raw = route.query.tag
  const list = Array.isArray(raw) ? raw : raw === undefined ? [] : [raw]
  return list.filter((tag): tag is string => typeof tag === 'string' && tag !== '')
}

const term = ref(typeof route.query.q === 'string' ? route.query.q : '')
const tags = ref<string[]>(queryTags())

watch(
  () => route.query,
  () => {
    term.value = typeof route.query.q === 'string' ? route.query.q : ''
    tags.value = queryTags()
  },
)

const query = computed(() => ({ q: term.value, tags: tags.value, archived: true, limit: 50 }))
const { result, error, busy } = useSearch(query)
const groups = computed(() => (result.value === null ? [] : toGroups(result.value)))
const total = computed(() => groups.value.reduce((sum, group) => sum + group.hits.length, 0))

function syncAddress(): void {
  void router.replace({ name: 'search', query: { q: term.value.trim() || undefined, tag: tags.value } })
}


function onTags(names: string[]): void {
  tags.value = names
  syncAddress()
}
</script>

<template>
  <div class="head">
    <h1>Zoeken</h1>
  </div>

  <form
    class="search-form"
    role="search"
    @submit.prevent="syncAddress"
  >
    <label
      for="search-term"
      class="visually-hidden"
    >Zoekterm</label>
    <input
      id="search-term"
      v-model="term"
      class="input"
      type="search"
      maxlength="100"
      autocomplete="off"
      placeholder="Zoek in projecten, taken en ideeën"
      @change="syncAddress"
    >
  </form>

  <TagFilter
    :model-value="tags"
    :options="knownTags"
    @update:model-value="onTags"
  />

  <p
    class="hint"
    role="status"
  >
    <template v-if="error">
      <span class="form-error">Zoeken mislukt: {{ error }}</span>
    </template>
    <template v-else-if="result === null && !busy">
      Typ minstens {{ minSearchLength }} tekens of kies een tag.
    </template>
    <template v-else-if="result === null">
      Zoeken…
    </template>
    <template v-else-if="total === 0">
      Niets gevonden.
    </template>
    <template v-else>
      {{ total }} resultaten.
    </template>
  </p>

  <section
    v-for="group in groups"
    :key="group.kind"
    class="group"
    :aria-labelledby="`results-${group.kind}`"
  >
    <h2 :id="`results-${group.kind}`">
      {{ group.title }}
    </h2>
    <ul class="hits">
      <li
        v-for="hit in group.hits"
        :key="hit.key"
      >
        <RouterLink
          :to="hit.to"
          class="hit"
        >
          <span class="code">{{ hit.code }}</span>
          <span
            class="title"
            :class="{ done: hit.done }"
          ><MarkedText
            :text="hit.label"
            :term="term"
          /></span>
          <TagList :tags="hit.tags" />
          <span
            v-if="hit.meta"
            class="meta"
          >{{ hit.meta }}</span>
        </RouterLink>
      </li>
    </ul>
    <p
      v-if="group.more"
      class="hint"
    >
      Er zijn meer {{ group.title.toLowerCase() }}; maak de zoekterm specifieker.
    </p>
  </section>
</template>

<style scoped>
.head {
  display: flex;
  align-items: center;
}

.search-form .input {
  box-sizing: border-box;
  width: 100%;
  max-width: 560px;
}


.group h2 {
  margin: 0 0 8px;
  font-size: var(--text-base);
}

.hits {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.hit {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 14px;
  min-height: var(--target-min);
  box-sizing: border-box;
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
  color: var(--color-text);
  text-decoration: none;
}

.hit:hover {
  box-shadow: var(--shadow-hover);
}

.code {
  min-width: 72px;
  color: var(--color-text-muted);
  font-size: var(--text-xs);
  font-weight: 600;
}

.title {
  flex: 1 1 240px;
  min-width: 0;
  font-weight: 500;
  overflow-wrap: anywhere;
}

.title.done {
  text-decoration: line-through;
}

.meta {
  color: var(--color-text-muted);
  font-size: var(--text-sm);
}
</style>
