<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import { RouterView, useRoute } from 'vue-router'

import CookBanner from './components/CookBanner.vue'
import MasterPane from './components/MasterPane.vue'
import PwaHeader from './components/PwaHeader.vue'
import StatusNotices from './components/StatusNotices.vue'
import TabBar from './components/TabBar.vue'
import { SPLIT, useMedia } from './tablet'
import { useUpright } from './upright'

/**
 * Shell of the mobile app (ADR 0053): fixed header, the screen, a floating tab bar. Only `.app-scroll`
 * scrolls, never the page, so header and tab bar cannot move (ADR 0079). Sign-in and the "not available"
 * page have no tab bar. Nothing here links to the desktop app.
 * On a tablet the tab bar is a menu on the left and an opened item has its list beside it (ADR 0105).
 */
const route = useRoute()

// Lijstjes are used while walking through a shop: they never turn along with the phone.
useUpright(() => route.meta.part === 'lists')

/** The list that belongs beside a detail screen. */
const lists = {
  report: defineAsyncComponent(() => import('./views/ReportsView.vue')),
  wine: defineAsyncComponent(() => import('./views/WinesView.vue')),
  list: defineAsyncComponent(() => import('./views/ListsView.vue')),
}
const split = useMedia(SPLIT)
const master = computed(() => {
  if (!split.value) return null
  if (route.name === 'report') return lists.report
  if (route.name === 'wine') return lists.wine
  return route.meta.part === 'lists' && route.meta.detail === true ? lists.list : null
})
</script>

<template>
  <PwaHeader v-if="route.meta.public !== true" />
  <MasterPane
    v-if="master !== null"
    :list="master"
  />
  <div class="app-scroll">
    <template v-if="route.meta.public !== true">
      <div class="header-space" />
      <CookBanner />
    </template>
    <StatusNotices />
    <!-- By address: from one item to the next is a new screen, also when the list beside it stays. -->
    <RouterView :key="route.path" />
  </div>
  <TabBar v-if="route.meta.public !== true && route.name !== 'unavailable'" />
</template>
