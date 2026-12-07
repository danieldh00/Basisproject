<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import TagChip from '@/components/tags/TagChip.vue'
import { useTags } from '@/composables/useTags'

/**
 * Tag management (ADR 0024): every tag with how often it is used; the side panel renames, recolours or
 * deletes one. New tags are made by typing them on a project or idea.
 */
const route = useRoute()
const router = useRouter()
const { tags, loaded, error, refresh } = useTags()

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null))
const panelOpen = computed(() => route.name === 'tag')

// Counts change as projects and ideas are edited elsewhere; fetch them fresh when the list was loaded before.
onMounted(() => {
  if (loaded.value) void refresh()
})

async function onChanged(): Promise<void> {
  await refresh()
}

async function onDeleted(): Promise<void> {
  await refresh()
  await router.push({ name: 'tags' })
}

function usage(projects: number, ideas: number): string {
  const parts = [`${String(projects)} ${projects === 1 ? 'project' : 'projecten'}`, `${String(ideas)} ${ideas === 1 ? 'idee' : 'ideeën'}`]
  return parts.join(' · ')
}
</script>

<template>
  <div class="head">
    <h1>Tags</h1>
  </div>

  <div
    class="layout"
    :class="{ 'with-panel': panelOpen }"
  >
    <div class="list-area">
      <p class="hint">
        Een nieuwe tag maak je door hem bij een project of idee te typen.
      </p>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        Tags laden mislukt: {{ error }}
      </p>
      <p
        v-else-if="!loaded"
        class="hint"
      >
        Tags laden…
      </p>
      <p
        v-else-if="tags.length === 0"
        class="hint"
      >
        Nog geen tags.
      </p>
      <ul
        v-else
        class="tags"
      >
        <li
          v-for="tag in tags"
          :key="tag.id"
        >
          <RouterLink
            :to="{ name: 'tag', params: { id: tag.id } }"
            class="row"
            :class="{ selected: tag.id === selectedId }"
            :aria-current="tag.id === selectedId ? 'true' : undefined"
          >
            <TagChip
              :name="tag.name"
              :color="tag.color"
            />
            <span class="usage">{{ usage(tag.project_count, tag.idea_count) }}</span>
          </RouterLink>
        </li>
      </ul>
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :tags="loaded ? tags : null"
        class="panel-area"
        @changed="onChanged"
        @deleted="onDeleted"
      />
    </RouterView>
  </div>
</template>

<style scoped>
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

.tags {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px 14px;
  min-height: var(--target-min);
  box-sizing: border-box;
  padding: 12px 14px;
  border-radius: 10px;
  background: var(--color-surface);
  box-shadow: 0 1px 2px rgb(41 37 36 / 8%);
  color: var(--color-text);
  text-decoration: none;
}

.row:hover {
  box-shadow: 0 2px 6px rgb(41 37 36 / 16%);
}

.row.selected {
  outline: 2px solid var(--color-accent);
}

.usage {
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
