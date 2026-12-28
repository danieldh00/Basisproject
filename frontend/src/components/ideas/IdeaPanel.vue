<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { archiveIdea, convertIdea, fetchIdea, type Idea } from '@/api/ideas'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

import IdeaForm from './IdeaForm.vue'

/**
 * Side panel next to the list (design "Ideeën A", like "Bewerken A" for projects): edit, convert, archive.
 * Routed (`/ideeen/:id`), so an idea can be linked and the back button closes it.
 */
/** `ideas` is the list, or null while it is still loading. */
const props = defineProps<{ id: string; ideas: readonly Idea[] | null }>()
const emit = defineEmits<{ saved: [idea: Idea]; archived: [idea: Idea] }>()

const loaded = ref<Idea | null>(null)
const loadError = ref<string | null>(null)
const heading = ref<HTMLElement | null>(null)
const form = ref<{ saveChanges: () => Promise<boolean> } | null>(null)
const archiving = useSubmit()
const converting = useSubmit()

/** The list already holds active ideas; only a direct link to an archived (or unknown) one needs a fetch. */
const idea = computed<Idea | null>(
  () => props.ideas?.find((i) => i.id === props.id) ?? (loaded.value?.id === props.id ? loaded.value : null),
)

async function load(): Promise<void> {
  loadError.value = null
  if (props.ideas === null || idea.value !== null) return
  const id = props.id
  try {
    const fetched = await fetchIdea(id)
    // The owner may have opened another idea meanwhile; a late answer must not land on it.
    if (props.id === id) loaded.value = fetched
  } catch (e) {
    if (props.id === id) loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

/** Focus the panel heading when it opens or switches idea, so keyboard and screen reader users land in it. */
async function focusHeading(): Promise<void> {
  await nextTick()
  heading.value?.focus()
}

onMounted(async () => {
  await load()
  await focusHeading()
})
watch(
  () => props.id,
  async () => {
    await load()
    await focusHeading()
  },
)
// A deep link can open the panel before the list has loaded; look the idea up once the list is there.
watch(
  () => props.ideas === null,
  () => load(),
)

function onSaved(saved: Idea): void {
  if (loaded.value?.id === saved.id) loaded.value = saved
  emit('saved', saved)
}

async function onConvert(): Promise<void> {
  const current = idea.value
  if (current === null) return
  const converted = await converting.attempt(async () => {
    // Text that was typed but not saved yet belongs to the project too.
    if ((await form.value?.saveChanges()) === false) return null
    try {
      return await convertIdea(current.id)
    } catch (e) {
      // Converted elsewhere in the meantime (409): show the server's state, then report the error.
      if (e instanceof ApiError && e.status === 409) onSaved(await fetchIdea(current.id))
      throw e
    }
  })
  if (converted !== null) onSaved(converted)
}

async function onArchive(): Promise<void> {
  const current = idea.value
  if (current === null) return
  const archived = await archiving.attempt(async () => ((await form.value?.saveChanges()) === false ? null : archiveIdea(current.id)))
  if (archived !== null) emit('archived', archived)
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="paneel-titel"
  >
    <div class="panel-head">
      <h2
        id="paneel-titel"
        ref="heading"
        tabindex="-1"
      >
        {{ idea ? `${idea.code} bewerken` : 'Idee' }}
      </h2>
      <RouterLink
        :to="{ name: 'ideas' }"
        class="close"
        aria-label="Paneel sluiten"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="20"
          height="20"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
        ><path d="M6 6l12 12M18 6L6 18" /></svg>
      </RouterLink>
    </div>

    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      {{ loadError }}
    </p>
    <p
      v-else-if="idea === null"
      class="hint"
    >
      Idee laden…
    </p>
    <template v-else>
      <p
        v-if="idea.archived_at"
        class="hint"
      >
        Dit idee is gearchiveerd. Zet het terug via het archief.
      </p>
      <IdeaForm
        ref="form"
        :key="`${idea.id}-${idea.status}`"
        :idea="idea"
        @saved="onSaved"
      />

      <div
        v-if="idea.project"
        class="convert done"
      >
        <span class="convert-text">
          Omgezet naar project<template v-if="idea.converted_at"> op {{ formatDateTime(idea.converted_at) }}</template>:
        </span>
        <RouterLink
          :to="{ name: 'project', params: { id: idea.project.id } }"
          class="project-link"
        >
          {{ idea.project.code }} {{ idea.project.name }}
        </RouterLink>
      </div>
      <div
        v-else-if="!idea.archived_at"
        class="convert"
      >
        <span class="convert-text">Klaar om aan te werken? Maak er een project van.</span>
        <button
          type="button"
          class="btn btn-primary"
          :disabled="converting.busy.value"
          @click="onConvert"
        >
          Omzetten naar project
        </button>
        <p
          v-if="converting.error.value"
          class="form-error"
          role="alert"
        >
          Omzetten mislukt: {{ converting.error.value }}
        </p>
      </div>

      <div
        v-if="!idea.archived_at"
        class="archive"
      >
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="archiving.busy.value"
          @click="onArchive"
        >
          Archiveren
        </button>
        <p
          v-if="archiving.error.value"
          class="form-error"
          role="alert"
        >
          Archiveren mislukt: {{ archiving.error.value }}
        </p>
      </div>
      <p class="hint">
        Vastgelegd {{ formatDateTime(idea.created_at) }} · laatst gewijzigd {{ formatDateTime(idea.updated_at) }}
      </p>
    </template>
  </aside>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: var(--text-lg);
}

/* Focus is moved here by script for screen readers; the heading is not a control, so no focus ring. */
h2:focus {
  outline: none;
}

.close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
}

.convert {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--tone-orange-bg);
}

.convert.done {
  background: var(--tone-green-bg);
}

.convert-text {
  flex: 1 1 200px;
}

.project-link {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  font-weight: 600;
  overflow-wrap: anywhere;
}

.convert .form-error {
  flex-basis: 100%;
  margin: 0;
}

.archive {
  display: flex;
  flex-direction: column;
  gap: 6px;
  align-items: flex-start;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}
</style>
