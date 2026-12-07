<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { listIdeas, restoreIdea, type Idea } from '@/api/ideas'
import { withAllTags } from '@/api/tags'
import ArchivedIdeas from '@/components/ideas/ArchivedIdeas.vue'
import IdeaFilter from '@/components/ideas/IdeaFilter.vue'
import IdeaList from '@/components/ideas/IdeaList.vue'
import { filterIdeas, removeIdea, upsertIdea, type IdeaFilter as Filter } from '@/components/ideas/list'
import QuickCapture from '@/components/ideas/QuickCapture.vue'
import TagFilter from '@/components/tags/TagFilter.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Ideas (P2, design "Ideeën A"): capture with one field, a newest-first list with status filter and the
 * edit panel as child route. The list keeps its data while the panel opens and closes.
 */
const route = useRoute()
const router = useRouter()

const ideas = ref<Idea[] | null>(null)
const loadError = ref<string | null>(null)
const filter = ref<Filter>('all')
const tagFilter = ref<string[]>([])
const showArchive = ref(false)
const lastArchived = ref<Idea | null>(null)
const undo = useSubmit()
/** Bumped when the archive changes elsewhere (archive, undo), so an open archive list reloads. */
const archiveVersion = ref(0)

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null))
const panelOpen = computed(() => route.name === 'idea')
const visible = computed(() => withAllTags(filterIdeas(ideas.value ?? [], filter.value), tagFilter.value))

onMounted(async () => {
  try {
    ideas.value = await listIdeas()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

function onCreated(idea: Idea): void {
  lastArchived.value = null
  ideas.value = upsertIdea(ideas.value ?? [], idea)
  // A new idea is always Nieuw; make sure the owner sees it.
  if (filter.value !== 'all' && filter.value !== idea.status) filter.value = 'all'
  if (withAllTags([idea], tagFilter.value).length === 0) tagFilter.value = []
}

function onSaved(idea: Idea): void {
  lastArchived.value = null
  // An archived idea opened via a direct link can be edited, but it does not belong in the list.
  if (idea.archived_at === null) ideas.value = upsertIdea(ideas.value ?? [], idea)
}

async function onArchived(idea: Idea): Promise<void> {
  ideas.value = removeIdea(ideas.value ?? [], idea.id)
  lastArchived.value = idea
  archiveVersion.value += 1
  await router.push({ name: 'ideas' })
}

function onRestored(idea: Idea): void {
  ideas.value = upsertIdea(ideas.value ?? [], idea)
}

async function onUndo(): Promise<void> {
  const idea = lastArchived.value
  if (idea === null) return
  const restored = await undo.attempt(() => restoreIdea(idea.id))
  if (restored !== null) {
    onRestored(restored)
    lastArchived.value = null
    archiveVersion.value += 1
  }
}
</script>

<template>
  <div class="head">
    <h1>Ideeën</h1>
    <button
      type="button"
      class="btn btn-secondary"
      :aria-pressed="showArchive"
      @click="showArchive = !showArchive"
    >
      {{ showArchive ? 'Archief verbergen' : 'Archief tonen' }}
    </button>
  </div>

  <div
    class="notice"
    role="status"
  >
    <template v-if="lastArchived">
      <span>{{ lastArchived.code }} is gearchiveerd.</span>
      <button
        type="button"
        class="btn-link"
        :disabled="undo.busy.value"
        @click="onUndo"
      >
        Ongedaan maken
      </button>
      <span
        v-if="undo.error.value"
        class="form-error"
      >Terugzetten mislukt: {{ undo.error.value }}</span>
    </template>
  </div>

  <div
    class="layout"
    :class="{ 'with-panel': panelOpen }"
  >
    <div class="list-area">
      <QuickCapture @created="onCreated" />
      <p
        v-if="loadError"
        class="form-error"
        role="alert"
      >
        Ideeën laden mislukt: {{ loadError }}
      </p>
      <p
        v-else-if="ideas === null"
        class="hint"
      >
        Ideeën laden…
      </p>
      <template v-else>
        <IdeaFilter v-model="filter" />
        <div class="tag-row">
          <TagFilter
            v-model="tagFilter"
            :items="ideas"
          />
          <RouterLink
            :to="{ name: 'tags' }"
            class="manage-tags"
          >
            Tags beheren
          </RouterLink>
        </div>
        <p
          v-if="ideas.length === 0"
          class="hint"
        >
          Nog geen ideeën. Leg je eerste idee hierboven vast.
        </p>
        <p
          v-else-if="visible.length === 0"
          class="hint"
        >
          Geen ideeën met dit filter.
        </p>
        <IdeaList
          v-else
          :ideas="visible"
          :selected-id="selectedId"
        />
      </template>
      <ArchivedIdeas
        v-if="showArchive"
        :key="archiveVersion"
        @restored="onRestored"
      />
    </div>
    <RouterView v-slot="{ Component }">
      <component
        :is="Component"
        v-if="Component"
        :ideas="ideas"
        class="panel-area"
        @saved="onSaved"
        @archived="onArchived"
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

.notice {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  /* Always rendered (also when empty) so screen readers know the live region before a message arrives. */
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

/* Narrow screens: the panel comes first, so it is what the owner sees after tapping an idea. */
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
.tag-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px 16px;
}

.manage-tags {
  display: inline-flex;
  align-items: center;
  min-height: 32px;
  margin-left: auto;
  font-size: 0.875rem;
}
</style>
