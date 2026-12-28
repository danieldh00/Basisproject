<script setup lang="ts">
import { ideaStatusLabels, type IdeaStatus } from '@/api/ideas'

defineProps<{ status: IdeaStatus }>()
</script>

<template>
  <span :class="['pill', status]">{{ ideaStatusLabels[status] }}</span>
</template>

<style scoped>
/* Colour pairs pass 4.5:1 and also differ in lightness, so status never depends on hue alone (the label says it too). */
.pill {
  display: inline-block;
  padding: 2px 10px;
  border-radius: var(--radius-pill);
  font-size: var(--text-xs);
  font-weight: 600;
  white-space: nowrap;
}

.new {
  background: var(--tone-orange-bg);
  color: var(--tone-orange-text);
}

.exploring {
  background: var(--tone-blue-bg);
  color: var(--tone-blue-text);
}

.parked {
  background: var(--tone-gray-bg);
  color: var(--tone-gray-text);
}

.converted {
  background: var(--tone-green-bg);
  color: var(--tone-green-text);
}
</style>
