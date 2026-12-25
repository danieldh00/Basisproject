<script setup lang="ts">
import { RouterView } from 'vue-router'

import AppHeader from './components/AppHeader.vue'
import DevBanner from './components/DevBanner.vue'
import { session } from './session'
</script>

<template>
  <DevBanner />
  <div
    class="shell"
    :class="{ 'with-menu': session.user }"
  >
    <AppHeader />
    <main class="app-main">
      <RouterView />
    </main>
  </div>
</template>

<style scoped>
.app-main {
  display: flex;
  flex-direction: column;
  gap: 20px;
  width: 100%;
  min-width: 0;
  max-width: var(--content-max);
  margin: 0 auto;
  padding: 20px var(--space-page) 32px;
}

/* From 720 px the menu is a rail on the left; the parts of the header take their own place in this grid (AppHeader.vue). */
@media (width >= 720px) {
  .with-menu {
    display: grid;
    grid-template-columns: 112px minmax(0, 1fr);
    grid-template-rows: auto auto 1fr;
    min-height: calc(100dvh - 28px);
  }

  .with-menu > .app-main {
    grid-row: 3;
    grid-column: 2;
    padding-left: 12px;
  }
}
</style>
