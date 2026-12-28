<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import type { Tile } from './tiles'

/** One large button on the start screen (dashboard and phone app): icon, name and a line of figures. */
const props = defineProps<{ tile: Tile }>()

const link = computed(() => ('to' in props.tile.target ? { is: RouterLink, to: props.tile.target.to } : { is: 'a', href: props.tile.target.href }))
</script>

<template>
  <component
    v-bind="link"
    :is="link.is"
    class="tile"
    :class="[tile.size, { lit: tile.hot }]"
  >
    <span class="top">
      <svg
        aria-hidden="true"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.6"
        stroke-linecap="round"
        stroke-linejoin="round"
      ><path :d="tile.icon" /></svg>
      <span
        v-if="tile.ok"
        class="ok"
        aria-hidden="true"
      />
    </span>
    <span class="text">
      <span class="name">{{ tile.label }}</span>
      <span
        v-if="tile.line !== ''"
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
  justify-content: space-between;
  gap: 14px;
  min-width: 0;
  height: 100%;
  min-height: 0;
  padding: 24px;
  border: 1px solid transparent;
  border-radius: var(--radius-lg);
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;
}

.tile.lit {
  background: var(--color-lit);
}

.tile:not(.lit):hover {
  background: var(--color-raised);
}

.top {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

svg {
  width: 34px;
  height: 34px;
}

.ok {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  background: var(--color-ok);
}

.text {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}

.name {
  font-size: var(--text-xl);
  font-weight: 600;
  line-height: 1.2;
}

.line {
  font-size: var(--text-md);
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.line.hot {
  font-weight: 600;
}

@media (width >= 1100px) {
  .large svg {
    width: 64px;
    height: 64px;
  }

  .large .name {
    font-size: var(--text-3xl);
  }

  .large .line {
    font-size: var(--text-lg);
  }
}

@media (width < 720px) {
  .tile {
    padding: 16px;
    border-radius: var(--radius-md);
  }

  svg {
    width: 26px;
    height: 26px;
  }

  .name {
    font-size: var(--text-base);
  }

  .line {
    font-size: var(--text-sm);
  }
}
</style>
