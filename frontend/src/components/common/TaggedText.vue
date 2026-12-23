<script setup lang="ts">
import { computed } from 'vue'

import { splitTags } from '@/mentions'

/** Plain text with the tags (@name, ADR 0088) highlighted. */
const props = defineProps<{ text: string; tags: readonly string[] }>()
const parts = computed(() => splitTags(props.text, props.tags))
</script>

<template>
  <template
    v-for="(part, index) in parts"
    :key="index"
  >
    <span
      v-if="part.tag"
      class="tagged"
    >{{ part.text }}</span><template v-else>{{ part.text }}</template>
  </template>
</template>

<style scoped>
.tagged {
  padding: 0 4px;
  border-radius: 4px;
  background: #ffedd5;
  color: #9a3412;
  font-weight: 600;
}
</style>
