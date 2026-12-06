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
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
}

.new {
  background: #fff7ed;
  color: #9a3412;
}

.exploring {
  background: #e0f2fe;
  color: #075985;
}

.parked {
  background: #f5f5f4;
  color: #44403c;
}

.converted {
  background: #dcfce7;
  color: #166534;
}
</style>
