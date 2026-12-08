<script setup lang="ts">
import { computed, ref } from 'vue'

import { maxTagsPerItem, normalizeTagName, tagNamePattern, type TagColor } from '@/api/tags'
import { useTags } from '@/composables/useTags'

import TagChip from './TagChip.vue'

/**
 * Edits the tags of a project or idea: chips with a remove button and a field that adds a tag on Enter or
 * comma, with the known tags as suggestions. A new name becomes a new (grey) tag when the form is saved.
 */
const model = defineModel<string[]>({ required: true })
const props = defineProps<{ inputId: string; error?: string | null }>()

const { tags } = useTags()
const draft = ref('')
const problem = ref<string | null>(null)

const colorOf = computed(() => new Map<string, TagColor>(tags.value.map((tag) => [tag.name, tag.color])))
const suggestions = computed(() => tags.value.filter((tag) => !model.value.includes(tag.name)).map((tag) => tag.name))
const listId = computed(() => `${props.inputId}-suggestions`)
const hintId = computed(() => `${props.inputId}-hint`)

/** Adds the typed tag; says why when it cannot. Returns whether the field may be cleared. */
function add(): boolean {
  const name = normalizeTagName(draft.value)
  problem.value = null
  if (name === '') return true
  if (!tagNamePattern.test(name)) {
    problem.value = 'Een tag is hooguit 30 letters, cijfers of streepjes en begint met een letter of cijfer.'
    return false
  }
  if (!model.value.includes(name)) {
    if (model.value.length >= maxTagsPerItem) {
      problem.value = `Hooguit ${String(maxTagsPerItem)} tags.`
      return false
    }
    model.value = [...model.value, name]
  }
  draft.value = ''
  return true
}

function remove(name: string): void {
  model.value = model.value.filter((tag) => tag !== name)
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Enter' || event.key === ',') {
    event.preventDefault()
    add()
  } else if (event.key === 'Backspace' && draft.value === '' && model.value.length > 0) {
    model.value = model.value.slice(0, -1)
  }
}

/** A picked suggestion arrives as input; add it at once. Typing goes on as usual. */
function onInput(event: Event): void {
  if (event instanceof InputEvent && event.inputType !== 'insertReplacementText') return
  if (suggestions.value.includes(draft.value)) add()
}

defineExpose({ add })
</script>

<template>
  <div class="tag-input">
    <ul
      v-if="model.length > 0"
      class="chips"
      aria-label="Gekozen tags"
    >
      <li
        v-for="name in model"
        :key="name"
      >
        <TagChip
          :name="name"
          :color="colorOf.get(name) ?? 'gray'"
          removable
          @remove="remove(name)"
        />
      </li>
    </ul>
    <input
      :id="inputId"
      v-model="draft"
      class="input"
      type="text"
      maxlength="40"
      autocomplete="off"
      spellcheck="false"
      placeholder="Tag toevoegen…"
      :list="listId"
      :aria-describedby="hintId"
      :aria-invalid="problem || error ? 'true' : undefined"
      @keydown="onKeydown"
      @input="onInput"
      @blur="add"
    >
    <datalist :id="listId">
      <option
        v-for="name in suggestions"
        :key="name"
        :value="name"
      />
    </datalist>
    <p
      :id="hintId"
      :class="problem || error ? 'field-error' : 'hint'"
    >
      {{ problem ?? error ?? 'Enter of komma voegt toe.' }}
    </p>
  </div>
</template>

<style scoped>
.tag-input {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
