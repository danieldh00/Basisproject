<script setup lang="ts">
import { RouterLink } from 'vue-router'

/** Main navigation. Add an item here when a feature adds a top-level route. */
const items = [{ label: 'Overzicht', to: { name: 'home' } }] as const
</script>

<template>
  <header class="app-header">
    <RouterLink
      class="brand"
      :to="{ name: 'home' }"
    >
      Dashboard
    </RouterLink>
    <nav aria-label="Hoofdmenu">
      <ul>
        <li
          v-for="item in items"
          :key="item.label"
        >
          <RouterLink
            :to="item.to"
            class="nav-link"
          >
            {{ item.label }}
          </RouterLink>
        </li>
      </ul>
    </nav>
  </header>
</template>

<style scoped>
.app-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 24px;
  max-width: var(--content-max);
  margin: 0 auto;
  padding: 16px var(--space-page) 0;
}

.brand {
  flex: 1 1 auto;
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  color: var(--color-text);
  font-weight: 700;
  font-size: 1.125rem;
  text-decoration: none;
}

ul {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.nav-link {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 14px;
  border-radius: var(--radius-pill);
  color: var(--color-text-muted);
  text-decoration: none;
}

.nav-link.router-link-exact-active {
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
  font-weight: 500;
}
</style>
