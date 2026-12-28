<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { partRoutes } from '../router'
import { session } from '@/session'

import { hasPart } from '../state'

/**
 * Floating tab bar with a translucent blur: Start first, only the parts the user may open, and "Meer" last.
 * "Nieuw" (Vastleggen) is the plus button; the full word does not fit beside six other tabs on a phone.
 */
const route = useRoute()

const tabs = computed(() => {
  const all = [
    { part: 'start', name: partRoutes.start, label: 'Start', icon: 'M4 11l8-7 8 7v8a1 1 0 01-1 1h-4v-6H9v6H5a1 1 0 01-1-1z' },
    { part: 'projects', name: partRoutes.projects, label: 'Projecten', icon: 'M5 4h14v4H5zM5 10h14v4H5zM5 16h14v4H5z' },
    { part: 'reports', name: partRoutes.reports, label: 'Taken', icon: 'M4 5h16v11H9l-5 4z' },
    { part: 'recipes', name: partRoutes.recipes, label: 'Keuken', icon: 'M6 3h12v18H6zM9 8h6M9 12h6M9 16h4' },
    { part: 'lists', name: partRoutes.lists, label: 'Lijstjes', icon: 'M5 6h2M5 12h2M5 18h2M10 6h9M10 12h9M10 18h9' },
    { part: 'capture', name: partRoutes.capture, label: 'Nieuw', icon: 'M12 5v14M5 12h14' },
  ] as const
  return all.filter((tab) => hasPart(tab.part))
})

const moreIcon = 'M5 12h.01M12 12h.01M19 12h.01'
const menuOpen = ref(false)

/** Quick menu behind "Meer": shortcuts to screens that have no tab. The wine cellar is private per account (ADR 0066, ADR 0068). */
const menuItems = computed(() => {
  const items: { name: string; label: string }[] = []
  if ((session.user?.role === 'owner' || session.user?.role === 'recipes') && hasPart('recipes')) items.push({ name: 'wines', label: 'Wijnkelder' })
  if (hasPart('projects')) items.push({ name: 'status', label: 'Status' })
  items.push({ name: 'more', label: 'Account en meldingen' })
  return items
})

const moreActive = computed(() => route.name === 'more' || route.name === 'status' || route.name === 'wines' || route.name === 'wine' || route.name === 'taste')

/** The tab of the part the screen belongs to (a project page keeps Projecten lit); More has no part. */
function isActive(tab: { part: string | null; name: string }): boolean {
  // A screen that opens from "Meer" lights only that tab.
  return !moreActive.value && (tab.part === null ? route.name === tab.name : route.meta.part === tab.part)
}

const bar = ref<HTMLElement | null>(null)

/** A tap outside the bar and the menu closes it. (A fixed backdrop inside the bar cannot cover the screen: backdrop-filter.) */
function closeOutside(event: PointerEvent): void {
  if (menuOpen.value && !(event.target instanceof Node && bar.value?.contains(event.target))) menuOpen.value = false
}

onMounted(() => { document.addEventListener('pointerdown', closeOutside); })
onBeforeUnmount(() => { document.removeEventListener('pointerdown', closeOutside); })

watch(() => route.fullPath, () => {
  menuOpen.value = false
})
</script>

<template>
  <nav
    ref="bar"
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
    <button
      type="button"
      class="tab"
      :class="{ active: moreActive || menuOpen }"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      @click="menuOpen = !menuOpen"
      @keydown.esc="menuOpen = false"
    >
      <svg
        viewBox="0 0 24 24"
        width="24"
        height="24"
        aria-hidden="true"
      ><path
        :d="moreIcon"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      /></svg>
      <span>Meer</span>
    </button>
    <template v-if="menuOpen">
      <div
        class="menu"
        role="menu"
        @keydown.esc="menuOpen = false"
      >
        <RouterLink
          v-for="item in menuItems"
          :key="item.name"
          :to="{ name: item.name }"
          class="menu-item"
          role="menuitem"
        >
          {{ item.label }}
        </RouterLink>
      </div>
    </template>
  </nav>
</template>

<style scoped>
.tabbar {
  position: absolute;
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
  border: 1px solid var(--color-border);
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--color-surface) 96%, transparent);
  box-shadow: var(--shadow-float);
  backdrop-filter: blur(18px) saturate(1.4);
  -webkit-backdrop-filter: blur(18px) saturate(1.4);
}

.tab {
  display: flex;
  /* By the length of the label, so the longest one also fits its pill with seven tabs. */
  flex: 1 1 auto;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  min-width: 0;
  border-radius: calc(var(--radius-pill) - 4px);
  color: var(--color-text-muted);
  font-size: var(--text-2xs);
  letter-spacing: -0.02em;
  font-weight: 600;
  text-decoration: none;
  border: 0;
  background: none;
  font-family: inherit;
  cursor: pointer;
}

.menu {
  position: absolute;
  right: 4px;
  bottom: calc(100% + 8px);
  display: flex;
  flex-direction: column;
  min-width: 200px;
  padding: 6px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  box-shadow: var(--shadow-float);
  backdrop-filter: blur(18px) saturate(1.4);
  -webkit-backdrop-filter: blur(18px) saturate(1.4);
}

.menu-item {
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  color: var(--color-text);
  font-weight: 600;
  text-decoration: none;
}

.menu-item:active {
  background: var(--color-highlight);
}

.tab.active {
  background: var(--color-lit);
  color: var(--color-lit-text);
}

/* Tablet: the same tabs as a menu on the left, "Meer" at the bottom. */
@media (width >= 744px) and (height >= 600px) {
  .tabbar {
    top: 0;
    right: auto;
    bottom: 0;
    left: 0;
    flex-direction: column;
    justify-content: flex-start;
    gap: 6px;
    width: var(--rail);
    height: auto;
    margin: 0;
    padding: calc(var(--safe-top) + 12px) 8px calc(var(--safe-bottom) + 12px);
    border-width: 0 1px 0 0;
    border-color: var(--color-border);
    border-radius: 0;
    background: var(--color-surface);
    box-shadow: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
  }

  .tab {
    flex: 0 0 64px;
    font-size: var(--text-xs);
  }

  button.tab {
    margin-top: auto;
  }

  .menu {
    right: auto;
    bottom: calc(var(--safe-bottom) + 12px);
    left: calc(100% + 8px);
  }
}
</style>
