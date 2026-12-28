<script setup lang="ts">
import { computed } from 'vue'

import type { Tag } from '@/api/tags'

/**
 * Tag chips above a board or list: pressing one shows only the items with that tag; more pressed means
 * items with all of them. Offers the tags the items on screen carry, or a fixed list (`options`).
 */
const model = defineModel<string[]>({ required: true })
const props = defineProps<{ items?: readonly { tags: readonly Tag[] }[]; options?: readonly Tag[] }>()

const available = computed(() => {
  const byName = new Map<string, Tag>()
  for (const tag of props.options ?? []) byName.set(tag.name, tag)
  for (const item of props.items ?? []) for (const tag of item.tags) byName.set(tag.name, tag)
  // A pressed tag stays visible, also when no item on screen carries it any more.
  for (const name of model.value) if (!byName.has(name)) byName.set(name, { id: name, name, color: 'gray' })
  return [...byName.values()].sort((left, right) => left.name.localeCompare(right.name, 'nl'))
})

function toggle(name: string): void {
  model.value = model.value.includes(name) ? model.value.filter((tag) => tag !== name) : [...model.value, name]
}
</script>

<template>
  <div
    v-if="available.length > 0"
    class="tag-filter"
    role="group"
    aria-label="Filter op tag"
  >
    <span
      class="label"
      aria-hidden="true"
    >Tags:</span>
    <button
      v-for="tag in available"
      :key="tag.name"
      type="button"
      :class="['chip', `tag-${tag.color}`]"
      :aria-pressed="model.includes(tag.name)"
      @click="toggle(tag.name)"
    >
      {{ tag.name }}
    </button>
    <button
      v-if="model.length > 0"
      type="button"
      class="btn-link clear"
      @click="model = []"
    >
      Filter wissen
    </button>
  </div>
</template>

<style scoped>
.tag-filter {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
}

.label {
  color: var(--color-text-muted);
  font-size: var(--text-md);
}

.chip {
  min-height: 32px;
  padding: 0 12px;
  border: 2px solid transparent;
  border-radius: var(--radius-pill);
  font: inherit;
  font-size: var(--text-sm);
  font-weight: 500;
  cursor: pointer;
}

/* A 32px chip keeps a 44px target through the row gap and padding of the group (WCAG 2.5.8 needs 24px). */
.chip[aria-pressed='true'] {
  border-color: currentcolor;
}

.clear {
  min-height: 32px;
  font-size: var(--text-md);
}

</style>
