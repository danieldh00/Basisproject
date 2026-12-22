<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import type { Tile } from './tiles'

/** One large button on the start screen: icon, name and a line of figures. */
const props = defineProps<{ tile: Tile }>()

const link = computed(() => ('to' in props.tile.target ? { is: RouterLink, to: props.tile.target.to } : { is: 'a', href: props.tile.target.href }))
</script>

<template>
  <component
    v-bind="link"
    :is="link.is"
    class="tile"
  >
    <span class="icon">
      <svg
        aria-hidden="true"
        viewBox="0 0 24 24"
        width="30"
        height="30"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
      ><path :d="tile.icon" /></svg>
    </span>
    <span class="text">
      <span class="name">{{ tile.label }}</span>
      <span
        class="line"
        :class="{ hot: tile.hot }"
      >{{ tile.line ?? '…' }}</span>
    </span>
  </component>
</template>

<style scoped>
.tile {
  display: flex;
  flex-direction: column;
  gap: 18px;
  height: 100%;
  padding: 24px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;
}

.tile:hover {
  border-color: var(--color-accent);
}

.icon {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 56px;
  height: 56px;
  border-radius: var(--radius-md);
  background: #ffedd5;
  color: #9a3412;
}

.text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.name {
  font-size: 1.375rem;
  font-weight: 600;
  line-height: 1.3;
}

.line {
  font-size: 0.875rem;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.line.hot {
  color: #9a3412;
  font-weight: 600;
}

/* Phone: icon beside the text, so all buttons fit in a short scroll. */
@media (width < 720px) {
  .tile {
    flex-direction: row;
    align-items: center;
    gap: 14px;
    padding: 14px;
  }

  .icon {
    width: 44px;
    height: 44px;
  }

  .name {
    font-size: 1.0625rem;
  }
}
</style>
