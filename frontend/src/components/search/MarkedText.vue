<script setup lang="ts">
import { computed } from 'vue'

import { splitOnTerm } from './results'

/** A text with the search term marked, as in the result lists. */
const props = defineProps<{ text: string; term: string }>()
const parts = computed(() => splitOnTerm(props.text, props.term))
</script>

<template>
  <span><template
    v-for="(part, index) in parts"
    :key="index"
  ><mark v-if="part.match">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></span>
</template>

<style scoped>
mark {
  border-radius: 3px;
  padding: 0 1px;
  background: var(--color-highlight);
  color: inherit;
}
</style>
