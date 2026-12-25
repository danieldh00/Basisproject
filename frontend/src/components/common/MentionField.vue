<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'

import type { ReportPerson } from '@/api/reports'
import { matchingNames, openTag } from '@/mentions'

/**
 * A reply box that offers names after an @ (ADR 0088). Arrow keys and Enter or Tab choose, Escape closes. Other
 * attributes (id, rows, placeholder) go to the field itself. `single` is the one-line field of the phone app.
 */
defineOptions({ inheritAttrs: false })
const props = withDefaults(defineProps<{ people: readonly ReportPerson[]; single?: boolean }>(), { single: false })
const text = defineModel<string>({ required: true })

const field = ref<HTMLTextAreaElement | HTMLInputElement | null>(null)
const listId = useId()
const tag = ref<{ start: number; query: string } | null>(null)
const active = ref(0)

const names = computed(() => [...new Set(props.people.filter((person) => !person.you).map((person) => person.name))])
const choices = computed(() => (tag.value === null ? [] : matchingNames(names.value, tag.value.query)))

// The names open below the field, which can be the bottom edge of the screen; also follows the arrow keys in a long list.
watch([() => choices.value.length, active], async ([count]) => {
  if (count === 0) return
  await nextTick()
  const option = document.getElementById(`${listId}-${String(active.value)}`)
  // Not in jsdom, hence the check.
  if (typeof option?.scrollIntoView === 'function') option.scrollIntoView({ block: 'nearest' })
})

function look(): void {
  const cursor = field.value?.selectionStart ?? null
  const found = cursor === null ? null : openTag(field.value?.value ?? '', cursor)
  if (found?.start !== tag.value?.start || found?.query !== tag.value?.query) active.value = 0
  tag.value = found
}

function onInput(event: Event): void {
  text.value = (event.target as HTMLTextAreaElement | HTMLInputElement).value
  look()
}

async function choose(name: string): Promise<void> {
  const current = tag.value
  if (current === null) return
  const before = `${text.value.slice(0, current.start)}@${name} `
  text.value = before + text.value.slice(current.start + 1 + current.query.length).replace(/^ /, '')
  tag.value = null
  await nextTick()
  field.value?.focus()
  field.value?.setSelectionRange(before.length, before.length)
}

function onKeydown(event: KeyboardEvent): void {
  const count = choices.value.length
  if (count === 0 || event.isComposing) return
  if (event.key === 'ArrowDown') active.value = (active.value + 1) % count
  else if (event.key === 'ArrowUp') active.value = (active.value + count - 1) % count
  else if (event.key === 'Escape') tag.value = null
  else if ((event.key === 'Enter' || event.key === 'Tab') && !event.shiftKey) void choose(choices.value[active.value] ?? '')
  else return
  event.preventDefault()
  event.stopPropagation()
}

/** Moving the cursor with the keyboard or a tap can enter or leave a tag; Escape must not open it again. */
function onKeyup(event: KeyboardEvent): void {
  if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) look()
}
</script>

<template>
  <div class="mention-field">
    <component
      :is="props.single ? 'input' : 'textarea'"
      v-bind="$attrs"
      ref="field"
      class="input"
      :value="text"
      aria-autocomplete="list"
      :aria-controls="choices.length > 0 ? listId : undefined"
      :aria-activedescendant="choices.length > 0 ? `${listId}-${active}` : undefined"
      @input="onInput"
      @keydown="onKeydown"
      @keyup="onKeyup"
      @click="look"
      @blur="tag = null"
    />
    <ul
      v-if="choices.length > 0"
      :id="listId"
      class="names"
      :class="{ above: props.single }"
      role="listbox"
      aria-label="Iemand taggen"
    >
      <!-- mousedown.prevent keeps the focus (and the phone keyboard) in the field. -->
      <li
        v-for="(name, index) in choices"
        :id="`${listId}-${index}`"
        :key="name"
        role="option"
        :aria-selected="index === active"
        @mousedown.prevent
        @click="choose(name)"
      >
        {{ name }}
      </li>
    </ul>
  </div>
</template>

<style scoped>
.mention-field {
  position: relative;
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

textarea.input {
  padding: 10px 12px;
  resize: vertical;
}

.names {
  max-height: 220px;
  margin: 0;
  padding: 4px;
  overflow-y: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  list-style: none;
}

/* The phone's reply bar sits at the bottom of the screen: the names open upwards. */
.names.above {
  position: absolute;
  right: 0;
  bottom: calc(100% + 12px);
  left: 0;
}

.names li {
  display: flex;
  align-items: center;
  min-height: 44px;
  scroll-margin: 8px;
  padding: 4px 10px;
  border-radius: var(--radius-sm);
  cursor: pointer;
  overflow-wrap: anywhere;
}

.names li[aria-selected='true'],
.names li:hover {
  background: var(--tone-orange-bg);
  color: var(--tone-orange-text);
}
</style>
