<script setup lang="ts">
import type { TagColor } from '@/api/tags'

/** One tag as a small chip in its colour. With `removable` it carries a remove button. */
defineProps<{ name: string; color: TagColor; removable?: boolean }>()
const emit = defineEmits<{ remove: [] }>()
</script>

<template>
  <span :class="['tag-chip', `tag-${color}`]">
    <span class="tag-name">{{ name }}</span>
    <button
      v-if="removable"
      type="button"
      class="tag-remove"
      :aria-label="`Tag ${name} weghalen`"
      @click="emit('remove')"
    >
      <svg
        viewBox="0 0 16 16"
        width="12"
        height="12"
        aria-hidden="true"
      ><path
        d="M4 4l8 8M12 4l-8 8"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
      /></svg>
    </button>
  </span>
</template>

<style scoped>
.tag-chip {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  max-width: 100%;
  padding: 1px 10px;
  border-radius: var(--radius-pill);
  font-size: var(--text-sm);
  font-weight: 500;
  line-height: 1.5;
}

.tag-name {
  overflow-wrap: anywhere;
}

.tag-remove {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 24px;
  min-height: 24px;
  margin-right: -6px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: none;
  color: inherit;
  cursor: pointer;
}

/* Text on chip colour is 7:1 or better (WCAG AA with room to spare). */
</style>
