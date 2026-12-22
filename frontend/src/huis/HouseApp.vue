<script setup lang="ts">
import { RouterView } from 'vue-router'
</script>

<template>
  <main class="house">
    <RouterView />
  </main>
</template>

<style scoped>
/* Home Assistant shows this page full screen, also behind the notch and the home bar. */
.house {
  display: grid;
  align-items: center;
  min-height: 100dvh;
  padding: max(16px, env(safe-area-inset-top)) max(16px, env(safe-area-inset-right)) max(16px, env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left));
}
</style>
