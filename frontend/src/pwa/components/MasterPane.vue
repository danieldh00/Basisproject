<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch, type Component } from 'vue'
import { useRoute } from 'vue-router'

import { provideEmbedded } from '../embed'

/**
 * The list beside the opened item on a tablet (ADR 0105). It shows the same list screen as the phone and stays in place
 * while you go from item to item. The opened row is brought into view as soon as it is there.
 */
defineProps<{ list: Component }>()
provideEmbedded()

const route = useRoute()
const pane = ref<HTMLElement | null>(null)
let observer: MutationObserver | null = null

function showOpened(): boolean {
  const row = pane.value?.querySelector('.router-link-active')
  row?.scrollIntoView({ block: 'nearest' })
  return row != null
}

/** The rows arrive after the list has loaded, so keep looking until the opened one is there. */
function follow(): void {
  observer?.disconnect()
  if (pane.value === null || showOpened()) return
  observer = new MutationObserver(() => {
    if (showOpened()) observer?.disconnect()
  })
  observer.observe(pane.value, { childList: true, subtree: true })
}

onMounted(follow)
watch(() => route.path, () => { void nextTick(follow) })
onBeforeUnmount(() => { observer?.disconnect() })
</script>

<template>
  <aside
    ref="pane"
    class="master"
    aria-label="Overzicht"
  >
    <component :is="list" />
  </aside>
</template>
