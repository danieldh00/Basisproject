<script setup lang="ts">
import { RouterView, useRoute } from 'vue-router'

import CookBanner from './components/CookBanner.vue'
import PwaHeader from './components/PwaHeader.vue'
import StatusNotices from './components/StatusNotices.vue'
import TabBar from './components/TabBar.vue'
import { useUpright } from './upright'

/**
 * Shell of the mobile app (ADR 0053): fixed header, the screen, a floating tab bar. Only `.app-scroll`
 * scrolls, never the page, so header and tab bar cannot move (ADR 0079). Sign-in and the "not available"
 * page have no tab bar. Nothing here links to the desktop app.
 */
const route = useRoute()

// Lijstjes are used while walking through a shop: they never turn along with the phone.
useUpright(() => route.meta.part === 'lists')
</script>

<template>
  <PwaHeader v-if="route.meta.public !== true" />
  <div class="app-scroll">
    <template v-if="route.meta.public !== true">
      <div class="header-space" />
      <CookBanner />
    </template>
    <StatusNotices />
    <RouterView />
  </div>
  <TabBar v-if="route.meta.public !== true && route.name !== 'unavailable'" />
</template>
