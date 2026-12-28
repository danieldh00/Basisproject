<script setup lang="ts">
import { computed } from 'vue'

import { liveVersion, openPullsText, type ActivitySummary } from '@/api/activity'

import CiBadge from './CiBadge.vue'

/** One line on a project card (design B, ADR 0022): CI state, open pull requests and the live version. */
const props = defineProps<{ activity: ActivitySummary }>()

const version = computed(() => liveVersion(props.activity))
const pulls = computed(() => {
  const count = props.activity.open_pulls
  if (count === null || count === 0) return null
  return count === 1 ? '1 open PR' : `${openPullsText(count)} open PR's`
})
</script>

<template>
  <span class="badges">
    <CiBadge
      v-if="activity.ci_state !== null && activity.ci_state !== 'none'"
      :state="activity.ci_state"
    />
    <span v-if="pulls">{{ pulls }}</span>
    <span v-if="version">live {{ version }}</span>
  </span>
</template>

<style scoped>
.badges {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  min-width: 0;
  font-size: var(--text-xs);
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

/* Nothing to show (no CI, no PRs, no release): take no space on the card. */
.badges:empty {
  display: none;
}
</style>
