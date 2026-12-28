<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { activeCookSession, endCook } from '../recipes/cookSession'

/**
 * "Je kookt nog" (ADR 0060): shown on every screen except the cook view while a cooking session is open, so you can go
 * back to the step you were on. The cross stops the session.
 */
const route = useRoute()
const session = computed(() => (route.name === 'cook' ? null : activeCookSession()))
</script>

<template>
  <div
    v-if="session !== null"
    class="cook-banner"
    role="status"
  >
    <RouterLink
      :to="{ name: 'cook', params: { id: session.recipeId }, query: { s: String(session.step), ...(session.amount === null ? {} : { n: String(session.amount) }) } }"
      class="go"
    >
      <span class="hint">Je kookt nog</span>
      <strong>{{ session.title || 'Recept' }} · stap {{ session.step + 1 }}</strong>
    </RouterLink>
    <button
      type="button"
      class="stop"
      aria-label="Stop met koken"
      @click="endCook()"
    >
      ×
    </button>
  </div>
</template>

<style scoped>
.cook-banner {
  position: sticky;
  z-index: 20;
  top: calc(var(--header-h, 56px) + var(--safe-top, 0px) + 4px);
  margin: 0 var(--gap-page);
  display: flex;
  align-items: stretch;
  border-radius: var(--radius-sm);
  background: var(--color-fill);
  color: var(--color-fill-text);
  box-shadow: var(--shadow-float);
}

.go {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  padding: 8px 14px;
  color: inherit;
  text-decoration: none;
}

.go .hint {
  color: inherit;
  opacity: 0.85;
  font-size: var(--text-xs);
}

.go strong {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.stop {
  min-width: var(--target-min);
  border: 0;
  background: transparent;
  color: inherit;
  font-size: var(--text-2xl);
}
</style>
