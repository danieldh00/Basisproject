<script setup lang="ts">
import { RouterView, useRoute } from 'vue-router'

import CookBanner from './components/CookBanner.vue'
import PwaHeader from './components/PwaHeader.vue'
import StatusNotices from './components/StatusNotices.vue'
import TabBar from './components/TabBar.vue'

/**
 * Shell of the mobile app (ADR 0053): fixed header, the screen, a floating tab bar. Sign-in and the "not available"
 * page have no tab bar. Nothing here links to the desktop app.
 */
const route = useRoute()
</script>

<template>
  <template v-if="route.meta.public !== true">
    <PwaHeader />
    <div class="header-space" />
    <CookBanner />
  </template>
  <StatusNotices />
  <RouterView />
  <TabBar v-if="route.meta.public !== true && route.name !== 'unavailable'" />
</template>
