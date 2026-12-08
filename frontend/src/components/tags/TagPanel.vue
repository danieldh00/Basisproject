<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { deleteTag, normalizeTagName, tagColorLabels, tagColors, updateTag, type TagColor, type TagUsage } from '@/api/tags'
import { useSubmit } from '@/composables/useSubmit'

import TagChip from './TagChip.vue'

/**
 * Side panel of tag management: rename, pick a colour, delete. Deleting takes the tag off every project
 * and idea (they stay), so it asks once more first.
 */
/** `tags` is the list, or null while it is still loading. */
const props = defineProps<{ id: string; tags: readonly TagUsage[] | null }>()
const emit = defineEmits<{ changed: [tag: TagUsage]; deleted: [] }>()

const tag = computed(() => props.tags?.find((candidate) => candidate.id === props.id) ?? null)
const form = reactive<{ name: string; color: TagColor }>({ name: '', color: 'gray' })
const confirming = ref(false)
const heading = ref<HTMLElement | null>(null)
const saving = useSubmit()
const removing = useSubmit()

function reset(): void {
  form.name = tag.value?.name ?? ''
  form.color = tag.value?.color ?? 'gray'
  confirming.value = false
}

async function focusHeading(): Promise<void> {
  await nextTick()
  heading.value?.focus()
}

onMounted(async () => {
  reset()
  await focusHeading()
})
watch(
  () => props.id,
  async () => {
    reset()
    await focusHeading()
  },
)
watch(() => tag.value === null, reset)

async function onSubmit(): Promise<void> {
  const current = tag.value
  if (current === null) return
  const saved = await saving.attempt(() => updateTag(current.id, { name: normalizeTagName(form.name), color: form.color }))
  if (saved !== null) {
    form.name = saved.name
    emit('changed', saved)
  }
}

async function onDelete(): Promise<void> {
  const current = tag.value
  if (current === null) return
  const done = await removing.attempt(async () => {
    await deleteTag(current.id)
    return true
  })
  if (done !== null) emit('deleted')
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
        {{ tag ? `Tag ${tag.name}` : 'Tag' }}
      </h2>
      <RouterLink
        :to="{ name: 'tags' }"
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
      v-if="tags === null"
      class="hint"
    >
      Tag laden…
    </p>
    <p
      v-else-if="tag === null"
      class="form-error"
      role="alert"
    >
      Deze tag bestaat niet (meer).
    </p>
    <template v-else>
      <form
        class="tag-form"
        novalidate
        @submit.prevent="onSubmit"
      >
        <div class="form">
          <label for="tag-name">Naam</label>
          <input
            id="tag-name"
            v-model="form.name"
            class="input"
            type="text"
            required
            maxlength="40"
            autocomplete="off"
            spellcheck="false"
            aria-describedby="tag-name-hint"
            :aria-invalid="saving.fieldError('name') ? 'true' : undefined"
          >
          <p
            id="tag-name-hint"
            :class="saving.fieldError('name') ? 'field-error' : 'hint'"
          >
            {{ saving.fieldError('name') ?? 'Kleine letters, cijfers en streepjes. Hernoemen geldt overal.' }}
          </p>
        </div>

        <fieldset class="colors">
          <legend>Kleur</legend>
          <label
            v-for="color in tagColors"
            :key="color"
            class="color"
          >
            <input
              v-model="form.color"
              type="radio"
              name="tag-color"
              :value="color"
            >
            <TagChip
              :name="tagColorLabels[color]"
              :color="color"
            />
          </label>
        </fieldset>

        <p
          v-if="saving.error.value && !saving.fieldError('name')"
          class="form-error"
          role="alert"
        >
          Opslaan mislukt: {{ saving.error.value }}
        </p>
        <div class="actions">
          <button
            type="submit"
            class="btn btn-primary"
            :disabled="saving.busy.value"
          >
            Opslaan
          </button>
        </div>
      </form>

      <div class="delete">
        <p class="hint">
          In gebruik bij {{ tag.project_count }} {{ tag.project_count === 1 ? 'project' : 'projecten' }} en
          {{ tag.idea_count }} {{ tag.idea_count === 1 ? 'idee' : 'ideeën' }}.
        </p>
        <button
          v-if="!confirming"
          type="button"
          class="btn btn-secondary"
          @click="confirming = true"
        >
          Verwijderen
        </button>
        <template v-else>
          <p>De tag verdwijnt van alle projecten en ideeën. Die blijven zelf bestaan.</p>
          <div class="confirm">
            <button
              type="button"
              class="btn btn-danger"
              :disabled="removing.busy.value"
              @click="onDelete"
            >
              Ja, verwijderen
            </button>
            <button
              type="button"
              class="btn btn-secondary"
              @click="confirming = false"
            >
              Annuleren
            </button>
          </div>
        </template>
        <p
          v-if="removing.error.value"
          class="form-error"
          role="alert"
        >
          Verwijderen mislukt: {{ removing.error.value }}
        </p>
      </div>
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
  font-size: 1.125rem;
  overflow-wrap: anywhere;
}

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

.tag-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.colors {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin: 0;
  padding: 0;
  border: 0;
}

.colors legend {
  margin-bottom: 6px;
  padding: 0;
  font-weight: 600;
}

.color {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: var(--target-min);
  cursor: pointer;
}

.color input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.actions {
  display: flex;
  justify-content: flex-end;
}

.delete {
  display: flex;
  flex-direction: column;
  gap: 8px;
  align-items: flex-start;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.delete p {
  margin: 0;
}

.confirm {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
