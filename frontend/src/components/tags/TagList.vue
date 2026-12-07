<script setup lang="ts">
import type { Tag } from '@/api/tags'

import TagChip from './TagChip.vue'

/** The tags of a project or idea on a card or result row; nothing when there are none. */
defineProps<{ tags: readonly Tag[] }>()
</script>

<template>
  <ul
    v-if="tags.length > 0"
    class="tag-list"
    aria-label="Tags"
  >
    <li
      v-for="tag in tags"
      :key="tag.id"
    >
      <TagChip
        :name="tag.name"
        :color="tag.color"
      />
    </li>
  </ul>
</template>

<style scoped>
.tag-list {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
