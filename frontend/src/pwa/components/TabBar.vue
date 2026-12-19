<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { partRoutes } from '../router'
import { hasPart } from '../state'

/**
 * Floating tab bar with a translucent blur: Start first, only the parts the user may open, and "Meer" last.
 * "Vastleggen" is the plus button in the middle of the thumb zone.
 */
const route = useRoute()

/** The tab of the part the screen belongs to (a project page keeps Projecten lit); More has no part. */
function isActive(tab: { part: string | null; name: string }): boolean {
  return tab.part === null ? route.name === tab.name : route.meta.part === tab.part
}

const tabs = computed(() => {
  const all = [
    { part: 'start', name: partRoutes.start, label: 'Start', icon: 'M4 11l8-7 8 7v8a1 1 0 01-1 1h-4v-6H9v6H5a1 1 0 01-1-1z' },
    { part: 'projects', name: partRoutes.projects, label: 'Projecten', icon: 'M5 4h14v4H5zM5 10h14v4H5zM5 16h14v4H5z' },
    { part: 'reports', name: partRoutes.reports, label: 'Meldingen', icon: 'M4 5h16v11H9l-5 4z' },
    { part: 'recipes', name: partRoutes.recipes, label: 'Recepten', icon: 'M6 3h12v18H6zM9 8h6M9 12h6M9 16h4' },
    { part: 'capture', name: partRoutes.capture, label: 'Vastleggen', icon: 'M12 5v14M5 12h14' },
  ] as const
  const visible = all.filter((tab) => hasPart(tab.part))
  return [...visible, { part: null, name: 'more', label: 'Meer', icon: 'M5 12h.01M12 12h.01M19 12h.01' }]
})
</script>

<template>
  <nav
    class="tabbar"
    aria-label="Hoofdmenu"
  >
    <RouterLink
      v-for="tab in tabs"
      :key="tab.name"
      :to="{ name: tab.name }"
      class="tab"
      :class="{ active: isActive(tab) }"
      :aria-current="isActive(tab) ? 'page' : undefined"
    >
      <svg
        viewBox="0 0 24 24"
        width="24"
        height="24"
        aria-hidden="true"
      ><path
        :d="tab.icon"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      /></svg>
      <span>{{ tab.label }}</span>
    </RouterLink>
  </nav>
</template>

<style scoped>
.tabbar {
  position: fixed;
  z-index: 40;
  left: 12px;
  right: 12px;
  bottom: calc(8px + var(--safe-bottom));
  display: flex;
  justify-content: space-around;
  max-width: 480px;
  height: var(--tabbar-h);
  margin: 0 auto;
  padding: 4px;
  border: 1px solid rgb(255 255 255 / 55%);
  border-radius: 22px;
  background: rgb(255 255 255 / 66%);
  box-shadow: 0 8px 28px rgb(0 0 0 / 14%);
  backdrop-filter: blur(18px) saturate(1.4);
  -webkit-backdrop-filter: blur(18px) saturate(1.4);
}

.tab {
  display: flex;
  flex: 1 1 0;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  min-width: 0;
  border-radius: 18px;
  color: var(--color-text-muted);
  font-size: 0.64rem;
  font-weight: 600;
  text-decoration: none;
}

.tab.active {
  background: var(--color-highlight);
  color: #7c2d12;
}
</style>
